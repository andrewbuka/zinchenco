<?php
namespace Macroeffect2026;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function is_awards_page() {
    return is_page( (int) get_option( 'mae2026_page_id', 0 ) );
}

function template_include( $template ) {
    return is_awards_page() ? MAE2026_PATH . 'templates/app.php' : $template;
}

function public_no_cache() {
    if ( is_awards_page() ) {
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }
        nocache_headers();
        header( 'Vary: Cookie', false );
    }
}

function register_routes() {
    $base = 'macroeffect/v1';
    register_rest_route( $base, '/state', array(
        'methods' => 'GET', 'callback' => __NAMESPACE__ . '\\api_state',
        'permission_callback' => '__return_true',
    ) );
    register_rest_route( $base, '/login', array(
        'methods' => 'POST', 'callback' => __NAMESPACE__ . '\\api_login',
        'permission_callback' => '__return_true',
    ) );
    register_rest_route( $base, '/vote', array(
        'methods' => 'POST', 'callback' => __NAMESPACE__ . '\\api_vote',
        'permission_callback' => '__return_true',
    ) );
    register_rest_route( $base, '/admin/stats', array(
        'methods' => 'GET', 'callback' => __NAMESPACE__ . '\\api_admin_stats',
        'permission_callback' => function () { return current_user_can( 'manage_options' ); },
    ) );
}

function api_headers() {
    nocache_headers();
    header( 'Vary: Cookie', false );
}

function api_error( $code, $message, $status = 400 ) {
    return new \WP_Error( 'mae_' . $code, $message, array( 'status' => $status ) );
}

function set_session_cookie( $value, $expires ) {
    setcookie( 'mae2026_session', $value, array(
        'expires' => $expires,
        'path' => COOKIEPATH ? COOKIEPATH : '/',
        'secure' => is_ssl(),
        'httponly' => true,
        'samesite' => 'Lax',
    ) );
}

function session_row() {
    global $wpdb;
    $token = isset( $_COOKIE['mae2026_session'] ) && is_string( $_COOKIE['mae2026_session'] ) ? $_COOKIE['mae2026_session'] : '';
    if ( ! preg_match( '/^[a-f0-9]{64}$/', $token ) ) {
        return null;
    }
    return $wpdb->get_row( $wpdb->prepare(
        'SELECT token_hash,employee_id,csrf_hash,expires_at FROM ' . table( 'sessions' ) . ' WHERE token_hash=%s AND expires_at > %s',
        hash( 'sha256', $token ), utc_now()
    ), ARRAY_A );
}

function issue_session( $employee_id = null ) {
    global $wpdb;
    $token = bin2hex( random_bytes( 32 ) );
    $csrf = bin2hex( random_bytes( 32 ) );
    $expires = time() + 12 * HOUR_IN_SECONDS;
    $ok = $wpdb->insert( table( 'sessions' ), array(
        'token_hash' => hash( 'sha256', $token ),
        'employee_id' => $employee_id,
        'csrf_hash' => hash( 'sha256', $csrf ),
        'expires_at' => gmdate( 'Y-m-d H:i:s', $expires ),
        'created_at' => utc_now(),
    ), array( '%s', '%d', '%s', '%s', '%s' ) );
    if ( ! $ok ) {
        return null;
    }
    set_session_cookie( $token, $expires );
    return array( 'row' => array( 'token_hash' => hash( 'sha256', $token ), 'employee_id' => $employee_id, 'csrf_hash' => hash( 'sha256', $csrf ) ), 'csrf' => $csrf );
}

function rotate_csrf( $row ) {
    global $wpdb;
    $csrf = bin2hex( random_bytes( 32 ) );
    $wpdb->update( table( 'sessions' ), array( 'csrf_hash' => hash( 'sha256', $csrf ) ), array( 'token_hash' => $row['token_hash'] ) );
    return $csrf;
}

function check_csrf( $request, $row ) {
    $token = $request->get_header( 'X-Macro-CSRF' );
    return $row && is_string( $token ) && preg_match( '/^[a-f0-9]{64}$/', $token ) &&
        hash_equals( $row['csrf_hash'], hash( 'sha256', $token ) );
}

function public_state( $row, $csrf ) {
    global $wpdb;
    $close_at = ( new \DateTimeImmutable( '@' . deadline_timestamp() ) )->setTimezone( new \DateTimeZone( 'Europe/Minsk' ) );
    $default_deadline = settings()['deadline'] === defaults()['deadline'];
    $base = array(
        'voting_state' => voting_state(),
        'deadline' => settings()['deadline'] . ' Europe/Minsk',
        'deadline_label' => $default_deadline ? '25 декабря 2026 года включительно' : $close_at->format( 'd.m.Y в H:i' ) . ' по Минску',
        'deadline_short' => $default_deadline ? '25.12' : $close_at->format( 'd.m' ),
        'animations' => settings()['animations'] === '1',
        'csrf' => $csrf,
        'nominations' => nominations(),
    );
    if ( ! voting_open() ) {
        $base['kind'] = 'closed';
        return $base;
    }
    if ( ! $row || empty( $row['employee_id'] ) ) {
        $base['kind'] = 'welcome';
        return $base;
    }
    $person = $wpdb->get_row( $wpdb->prepare(
        'SELECT id,first_name,last_name,position,department,active FROM ' . table( 'people' ) . ' WHERE id=%d',
        $row['employee_id']
    ), ARRAY_A );
    if ( ! $person || ! $person['active'] ) {
        $base['kind'] = 'welcome';
        return $base;
    }
    $stage = (int) $wpdb->get_var( $wpdb->prepare(
        'SELECT completed_stage FROM ' . table( 'progress' ) . ' WHERE employee_id=%d', $person['id']
    ) );
    $base['person'] = public_person( $person );
    if ( $stage >= 3 ) {
        $base['kind'] = 'done';
        return $base;
    }
    $base['kind'] = 'voting';
    $base['stage'] = $stage + 1;
    $base['completed'] = $stage;
    $base['people'] = array_map( __NAMESPACE__ . '\\public_person', get_people() );
    return $base;
}

function api_state( $request ) {
    api_headers();
    $row = session_row();
    if ( ! $row ) {
        $new = issue_session();
        if ( ! $new ) {
            return api_error( 'server', 'Сервис временно недоступен.', 503 );
        }
        return rest_ensure_response( public_state( $new['row'], $new['csrf'] ) );
    }
    return rest_ensure_response( public_state( $row, rotate_csrf( $row ) ) );
}

function rate_limited() {
    $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
    $key = 'mae26_rate_' . substr( hash_hmac( 'sha256', $ip, wp_salt() ), 0, 40 );
    $count = (int) get_transient( $key ) + 1;
    set_transient( $key, $count, 15 * MINUTE_IN_SECONDS );
    return $count > 50;
}

function api_login( $request ) {
    global $wpdb;
    api_headers();
    if ( ! voting_open() ) {
        return api_error( 'closed', 'Голосование сейчас недоступно.', 403 );
    }
    $row = session_row();
    if ( ! check_csrf( $request, $row ) || ! empty( $row['employee_id'] ) ) {
        return api_error( 'session', 'Сессия истекла. Обновите страницу.', 403 );
    }
    if ( rate_limited() ) {
        return api_error( 'rate', 'Слишком много попыток. Попробуйте позже.', 429 );
    }
    $surname = $request->get_param( 'surname' );
    if ( ! is_string( $surname ) || mb_strlen( $surname ) > 100 ) {
        return api_error( 'name', 'Введите фамилию.' );
    }
    $key = normalize( $surname );
    if ( $key === '' ) {
        return api_error( 'name', 'Введите фамилию.' );
    }
    $matches = $wpdb->get_results( $wpdb->prepare(
        'SELECT id,first_name,last_name,patronymic,position,department FROM ' . table( 'people' ) .
        ' WHERE surname_key=%s AND active=1 ORDER BY first_name,id', $key
    ), ARRAY_A );
    if ( ! $matches ) {
        return api_error( 'not_found', 'Сотрудник с такой фамилией не найден. Пожалуйста, проверьте правильность написания.', 404 );
    }
    $selected = $request->get_param( 'employee_id' );
    if ( count( $matches ) > 1 && ! $selected ) {
        return rest_ensure_response( array( 'kind' => 'multiple', 'options' => array_map( function ( $person ) {
            return array(
                'id' => (int) $person['id'], 'name' => $person['first_name'] . ' ' . $person['last_name'],
                'patronymic' => $person['patronymic'], 'position' => $person['position'],
                'department' => $person['department'],
            );
        }, $matches ) ) );
    }
    $person = null;
    foreach ( $matches as $match ) {
        if ( ! $selected || (int) $selected === (int) $match['id'] ) {
            $person = $match;
            break;
        }
    }
    if ( ! $person ) {
        return api_error( 'name', 'Выберите сотрудника из найденного списка.' );
    }
    $stage = (int) $wpdb->get_var( $wpdb->prepare(
        'SELECT completed_stage FROM ' . table( 'progress' ) . ' WHERE employee_id=%d', $person['id']
    ) );
    if ( $stage >= 3 ) {
        return rest_ensure_response( array( 'kind' => 'already', 'person' => public_person( $person ) ) );
    }
    $wpdb->delete( table( 'sessions' ), array( 'token_hash' => $row['token_hash'] ), array( '%s' ) );
    $new = issue_session( (int) $person['id'] );
    if ( ! $new ) {
        return api_error( 'server', 'Сервис временно недоступен.', 503 );
    }
    return rest_ensure_response( public_state( $new['row'], $new['csrf'] ) );
}

function valid_choices( $choices, $self ) {
    global $wpdb;
    if ( ! is_array( $choices ) || count( $choices ) !== 3 ) {
        return api_error( 'count', 'Выберите ровно трёх сотрудников.' );
    }
    foreach ( $choices as $choice ) {
        if ( ! is_int( $choice ) || $choice < 1 ) {
            return api_error( 'choice', 'Некорректный выбор сотрудника.' );
        }
    }
    if ( count( array_unique( $choices ) ) !== 3 ) {
        return api_error( 'choice', 'Выберите трёх разных сотрудников.' );
    }
    if ( in_array( (int) $self, $choices, true ) ) {
        return api_error( 'self', 'В этой премии мы голосуем за коллег.' );
    }
    $count = (int) $wpdb->get_var( $wpdb->prepare(
        'SELECT COUNT(*) FROM ' . table( 'people' ) . ' WHERE active=1 AND id IN (%d,%d,%d)',
        $choices[0], $choices[1], $choices[2]
    ) );
    return $count === 3 ? true : api_error( 'choice', 'Один из выбранных сотрудников недоступен.' );
}

function lock_active_candidates( $ids ) {
    global $wpdb;
    $ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
    if ( ! $ids ) {
        return false;
    }
    sort( $ids, SORT_NUMERIC );
    $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
    $locked = $wpdb->get_col( $wpdb->prepare(
        'SELECT id FROM ' . table( 'people' ) . " WHERE active=1 AND id IN ($placeholders) ORDER BY id FOR UPDATE",
        $ids
    ) );
    return count( $locked ) === count( $ids );
}

function api_vote( $request ) {
    global $wpdb;
    api_headers();
    $row = session_row();
    if ( ! $row || ! $row['employee_id'] || ! check_csrf( $request, $row ) ) {
        return api_error( 'session', 'Сессия истекла. Войдите по фамилии ещё раз.', 403 );
    }
    if ( ! voting_open() || ! transactional_tables() ) {
        return api_error( 'closed', 'Голосование сейчас недоступно.', 403 );
    }
    $stage = $request->get_param( 'stage' );
    $choices = $request->get_param( 'choices' );
    if ( ! is_int( $stage ) || $stage < 1 || $stage > 3 ) {
        return api_error( 'stage', 'Некорректная номинация.' );
    }
    $valid = valid_choices( $choices, $row['employee_id'] );
    if ( is_wp_error( $valid ) ) {
        return $valid;
    }
    $progress = table( 'progress' );
    $drafts = table( 'drafts' );
    $votes = table( 'votes' );
    $wpdb->query( 'START TRANSACTION' );
    $self_active = $wpdb->get_var( $wpdb->prepare(
        'SELECT active FROM ' . table( 'people' ) . ' WHERE id=%d FOR UPDATE',
        $row['employee_id']
    ) );
    if ( (int) $self_active !== 1 ) {
        $wpdb->query( 'ROLLBACK' );
        return api_error( 'session', 'Сотрудник исключён из голосования. Обновите страницу.', 403 );
    }
    $status = $wpdb->get_row( $wpdb->prepare(
        "SELECT completed_stage FROM $progress WHERE employee_id=%d FOR UPDATE", $row['employee_id']
    ), ARRAY_A );
    if ( ! $status || ! voting_open() ) {
        $wpdb->query( 'ROLLBACK' );
        return api_error( 'closed', 'Голосование сейчас недоступно.', 403 );
    }
    $completed = (int) $status['completed_stage'];
    if ( $stage <= $completed ) {
        $wpdb->query( 'ROLLBACK' );
        return api_error( 'saved', 'Данные уже были сохранены. Обновите страницу.', 409 );
    }
    if ( $stage !== $completed + 1 ) {
        $wpdb->query( 'ROLLBACK' );
        return api_error( 'sequence', 'Сначала завершите предыдущую номинацию.', 409 );
    }
    if ( $stage < 3 ) {
        if ( ! lock_active_candidates( $choices ) ) {
            $wpdb->query( 'ROLLBACK' );
            return api_error( 'choice', 'Один из выбранных сотрудников уже недоступен. Обновите страницу.', 409 );
        }
        $ok = $wpdb->insert( $drafts, array(
            'employee_id' => $row['employee_id'], 'nomination' => $stage,
            'choices' => wp_json_encode( $choices ), 'confirmed_at' => utc_now(),
        ), array( '%d', '%d', '%s', '%s' ) );
        $updated = $ok ? $wpdb->update( $progress, array( 'completed_stage' => $stage ), array( 'employee_id' => $row['employee_id'] ), array( '%d' ), array( '%d' ) ) : false;
        if ( ! $ok || $updated !== 1 || $wpdb->query( 'COMMIT' ) === false ) {
            $wpdb->query( 'ROLLBACK' );
            return api_error( 'server', 'Не удалось сохранить выбор. Попробуйте ещё раз.', 503 );
        }
        return rest_ensure_response( public_state( $row, $request->get_header( 'X-Macro-CSRF' ) ) );
    }
    $old = $wpdb->get_results( $wpdb->prepare(
        "SELECT nomination,choices FROM $drafts WHERE employee_id=%d ORDER BY nomination FOR UPDATE",
        $row['employee_id']
    ), ARRAY_A );
    if ( count( $old ) !== 2 || (int) $old[0]['nomination'] !== 1 || (int) $old[1]['nomination'] !== 2 ) {
        $wpdb->query( 'ROLLBACK' );
        return api_error( 'incomplete', 'Не найдены две предыдущие номинации.', 409 );
    }
    $ballots = array();
    foreach ( $old as $saved ) {
        $ids = json_decode( $saved['choices'], true );
        $check = valid_choices( $ids, $row['employee_id'] );
        if ( is_wp_error( $check ) ) {
            $wpdb->query( 'ROLLBACK' );
            return api_error( 'incomplete', 'Ранее сохранённый выбор требует проверки администратором.', 409 );
        }
        $ballots[ (int) $saved['nomination'] ] = $ids;
    }
    $ballots[3] = $choices;
    $all_candidates = array();
    foreach ( $ballots as $ids ) {
        $all_candidates = array_merge( $all_candidates, $ids );
    }
    if ( ! lock_active_candidates( $all_candidates ) ) {
        $wpdb->query( 'ROLLBACK' );
        return api_error( 'choice', 'Один из выбранных сотрудников уже недоступен. Обновите страницу.', 409 );
    }
    foreach ( $ballots as $nomination => $ids ) {
        foreach ( $ids as $candidate ) {
            $ok = $wpdb->query( $wpdb->prepare(
                "INSERT INTO $votes (nomination,candidate_id,votes) VALUES (%d,%d,1)
                ON DUPLICATE KEY UPDATE votes=votes+1", $nomination, $candidate
            ) );
            if ( $ok === false ) {
                $wpdb->query( 'ROLLBACK' );
                return api_error( 'server', 'Не удалось зарегистрировать голоса.', 503 );
            }
        }
    }
    $ok = $wpdb->update( $progress, array( 'completed_stage' => 3, 'finished_at' => utc_now() ),
        array( 'employee_id' => $row['employee_id'] ), array( '%d', '%s' ), array( '%d' ) );
    if ( $ok !== 1 ) {
        $wpdb->query( 'ROLLBACK' );
        return api_error( 'server', 'Не удалось завершить голосование.', 503 );
    }
    $wpdb->delete( $drafts, array( 'employee_id' => $row['employee_id'] ), array( '%d' ) );
    $wpdb->delete( table( 'sessions' ), array( 'employee_id' => $row['employee_id'] ), array( '%d' ) );
    if ( $wpdb->query( 'COMMIT' ) === false ) {
        $wpdb->query( 'ROLLBACK' );
        return api_error( 'server', 'Не удалось завершить голосование.', 503 );
    }
    set_session_cookie( '', time() - HOUR_IN_SECONDS );
    return rest_ensure_response( array( 'kind' => 'done', 'person' => array(
        'id' => (int) $row['employee_id'],
        'name' => $wpdb->get_var( $wpdb->prepare(
            'SELECT CONCAT(first_name," ",last_name) FROM ' . table( 'people' ) . ' WHERE id=%d', $row['employee_id']
        ) ),
    ) ) );
}

function api_admin_stats( $request ) {
    api_headers();
    return rest_ensure_response( array( 'stats' => statistics(), 'updated_at' => wp_date( 'd.m.Y H:i:s', time(), new \DateTimeZone( 'Europe/Minsk' ) ) ) );
}
