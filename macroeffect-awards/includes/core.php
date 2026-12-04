<?php
namespace Macroeffect2026;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function table( $suffix ) {
    global $wpdb;
    return $wpdb->prefix . 'mae26_' . $suffix;
}

function utc_now() {
    return gmdate( 'Y-m-d H:i:s' );
}

function defaults() {
    return array(
        'status'     => 'paused',
        'deadline'   => '2026-12-26 00:00:00',
        'animations' => '1',
    );
}

function settings() {
    $saved = get_option( 'mae2026_settings', array() );
    return wp_parse_args( is_array( $saved ) ? $saved : array(), defaults() );
}

function deadline_timestamp() {
    try {
        $date = new \DateTimeImmutable( settings()['deadline'], new \DateTimeZone( 'Europe/Minsk' ) );
        return $date->getTimestamp();
    } catch ( \Exception $e ) {
        return 0;
    }
}

function voting_state() {
    if ( time() >= deadline_timestamp() ) {
        return 'closed';
    }
    return settings()['status'];
}

function voting_open() {
    return voting_state() === 'open';
}

function normalize( $value ) {
    $value = (string) $value;
    if ( class_exists( '\\Normalizer' ) ) {
        $value = \Normalizer::normalize( $value, \Normalizer::FORM_C );
    }
    $value = preg_replace( '/[\x{00A0}\x{2000}-\x{200B}\x{202F}\x{205F}\x{3000}]/u', ' ', $value );
    $value = preg_replace( '/[\x{2010}-\x{2015}\x{2212}\x{FE58}\x{FE63}\x{FF0D}]/u', '-', $value );
    $value = preg_replace( '/\s+/u', ' ', trim( $value ) );
    $value = mb_strtolower( $value, 'UTF-8' );
    return str_replace( 'ё', 'е', $value );
}

function clean_text( $value, $max = 255 ) {
    $value = trim( preg_replace( '/\s+/u', ' ', (string) $value ) );
    if ( class_exists( '\\Normalizer' ) ) {
        $value = \Normalizer::normalize( $value, \Normalizer::FORM_C );
    }
    return mb_substr( sanitize_text_field( $value ), 0, $max, 'UTF-8' );
}

function nominations() {
    return array(
        1 => array(
            'slug' => 'catalyst',
            'title' => 'КАТАЛИЗАТОР ГОДА',
            'subtitle' => 'Движущая сила коллектива',
            'symbol' => 'atom',
            'paragraphs' => array(
                'Номинация для сотрудников, которые не боятся проявлять инициативу, предлагают новые идеи, вдохновляют коллег и способствуют развитию института.',
                'Это люди, которые умеют увлечь окружающих своим энтузиазмом, находят нестандартные решения, открывают новые возможности и превращают даже самые сложные задачи в интересные проекты.',
                'Они не просто становятся участниками изменений, а сами запускают их.',
                'Как настоящие катализаторы, они ускоряют положительные процессы вокруг себя — без дополнительного повышения температуры и давления.',
            ),
            'question' => 'Вспомните коллег, чья энергия, инициативность и увлечённость своим делом особенно вдохновляли вас в этом году.',
        ),
        2 => array(
            'slug' => 'environment',
            'title' => 'БЛАГОПРИЯТНАЯ СРЕДА',
            'subtitle' => 'Душа коллектива',
            'symbol' => 'harmony',
            'paragraphs' => array(
                'Номинация для сотрудников, которые своим отношением к людям создают в институте атмосферу доброжелательности, взаимного уважения, доверия и хорошего настроения.',
                'Это коллеги, которые умеют поддержать в трудную минуту, найти нужные слова, разрядить напряжённую обстановку, объединить людей и сделать даже самый обычный рабочий день немного лучше.',
                'Их вклад не всегда можно измерить научными показателями, но именно благодаря таким людям коллектив становится настоящей командой.',
                'Ведь для развития любой культуры необходима благоприятная среда. И человеческий коллектив — не исключение.',
            ),
            'question' => 'Вспомните коллег, рядом с которыми вам особенно приятно работать, общаться и преодолевать повседневные трудности.',
        ),
        3 => array(
            'slug' => 'gold',
            'title' => 'ЗОЛОТОЙ ФОНД ИНСТИТУТА',
            'subtitle' => 'Профессионализм, которому доверяют',
            'symbol' => 'crystal',
            'paragraphs' => array(
                'Номинация для сотрудников, которые заслужили уважение коллег благодаря своему профессионализму, ответственности, компетентности и преданности своему делу.',
                'Это люди, на которых можно положиться в самых сложных ситуациях, к которым обращаются за советом, помощью или экспертным мнением. Они щедро делятся знаниями и опытом, помогают коллегам профессионально расти и своим примером поддерживают высокие стандарты работы института.',
                'Эта награда не зависит от возраста, должности, научной степени или продолжительности трудового стажа. Она отражает признание реального вклада человека в общее дело.',
                'В каждом научном институте есть бесценные коллекции, но его главное достояние — люди.',
            ),
            'question' => 'Вспомните коллег, чьи знания, профессиональные качества и надёжность вызывают у вас особое уважение.',
        ),
    );
}

function install_schema() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $people = table( 'people' );
    $progress = table( 'progress' );
    $drafts = table( 'drafts' );
    $votes = table( 'votes' );
    $sessions = table( 'sessions' );
    $nominations = table( 'nominations' );
    dbDelta( "CREATE TABLE $people (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        first_name varchar(100) NOT NULL,
        last_name varchar(100) NOT NULL,
        patronymic varchar(100) NOT NULL DEFAULT '',
        position varchar(255) NOT NULL,
        department varchar(255) NOT NULL,
        surname_key varchar(190) NOT NULL,
        identity_key char(64) NOT NULL,
        active tinyint(1) NOT NULL DEFAULT 1,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY surname_key (surname_key),
        KEY identity_key (identity_key),
        UNIQUE KEY identity_unique (identity_key)
    ) ENGINE=InnoDB $charset;" );
    dbDelta( "CREATE TABLE $progress (
        employee_id bigint(20) unsigned NOT NULL,
        completed_stage tinyint(3) unsigned NOT NULL DEFAULT 0,
        finished_at datetime NULL,
        PRIMARY KEY  (employee_id),
        KEY completed_stage (completed_stage)
    ) ENGINE=InnoDB $charset;" );
    dbDelta( "CREATE TABLE $drafts (
        employee_id bigint(20) unsigned NOT NULL,
        nomination tinyint(3) unsigned NOT NULL,
        choices longtext NOT NULL,
        confirmed_at datetime NOT NULL,
        PRIMARY KEY  (employee_id,nomination)
    ) ENGINE=InnoDB $charset;" );
    dbDelta( "CREATE TABLE $votes (
        nomination tinyint(3) unsigned NOT NULL,
        candidate_id bigint(20) unsigned NOT NULL,
        votes bigint(20) unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (nomination,candidate_id)
    ) ENGINE=InnoDB $charset;" );
    dbDelta( "CREATE TABLE $sessions (
        token_hash char(64) NOT NULL,
        employee_id bigint(20) unsigned NULL,
        csrf_hash char(64) NOT NULL,
        expires_at datetime NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (token_hash),
        KEY employee_id (employee_id),
        KEY expires_at (expires_at)
    ) ENGINE=InnoDB $charset;" );
    dbDelta( "CREATE TABLE $nominations (
        id tinyint(3) unsigned NOT NULL,
        slug varchar(40) NOT NULL,
        title varchar(100) NOT NULL,
        subtitle varchar(120) NOT NULL,
        description longtext NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY slug (slug)
    ) ENGINE=InnoDB $charset;" );
    foreach ( nominations() as $id => $item ) {
        $wpdb->replace( $nominations, array(
            'id' => $id,
            'slug' => $item['slug'],
            'title' => $item['title'],
            'subtitle' => $item['subtitle'],
            'description' => wp_json_encode( array( 'paragraphs' => $item['paragraphs'], 'question' => $item['question'] ), JSON_UNESCAPED_UNICODE ),
        ), array( '%d', '%s', '%s', '%s', '%s' ) );
    }
    if ( ! get_option( 'mae2026_settings' ) ) {
        add_option( 'mae2026_settings', defaults(), '', false );
    }
    update_option( 'mae2026_schema', MAE2026_VERSION, false );
}

function transactional_tables() {
    global $wpdb;
    foreach ( array( 'people', 'progress', 'drafts', 'votes', 'sessions' ) as $suffix ) {
        $name = table( $suffix );
        $engine = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', $name ), 1 );
        if ( strtolower( (string) $engine ) !== 'innodb' ) {
            return false;
        }
    }
    return true;
}

function create_page() {
    $id = (int) get_option( 'mae2026_page_id', 0 );
    if ( $id && get_post( $id ) ) {
        return;
    }
    $existing = get_page_by_path( 'macroeffect-2026' );
    if ( $existing ) {
        if ( get_post_meta( $existing->ID, '_mae2026_page', true ) ) {
            update_option( 'mae2026_page_id', $existing->ID, false );
        }
        return;
    }
    $id = wp_insert_post( array(
        'post_type' => 'page',
        'post_status' => 'publish',
        'post_name' => 'macroeffect-2026',
        'post_title' => 'МАКРОЭФФЕКТ — 2026',
        'post_content' => '',
    ), true );
    if ( ! is_wp_error( $id ) ) {
        update_post_meta( $id, '_mae2026_page', '1' );
        update_option( 'mae2026_page_id', $id, false );
    }
}

function activate() {
    if ( ! extension_loaded( 'mbstring' ) || ! extension_loaded( 'intl' ) || ! extension_loaded( 'zip' ) || ! extension_loaded( 'dom' ) ) {
        wp_die( esc_html__( 'Для МАКРОЭФФЕКТ нужны PHP-расширения mbstring, intl, zip и dom.', 'macroeffect-awards' ) );
    }
    install_schema();
    if ( ! transactional_tables() ) {
        wp_die( esc_html__( 'Таблицы МАКРОЭФФЕКТ должны использовать InnoDB.', 'macroeffect-awards' ) );
    }
    create_page();
}

function maybe_upgrade() {
    if ( get_option( 'mae2026_schema' ) !== MAE2026_VERSION ) {
        install_schema();
    }
}

function get_people( $active_only = true ) {
    global $wpdb;
    $where = $active_only ? 'WHERE active = 1' : '';
    return $wpdb->get_results( 'SELECT id, first_name, last_name, patronymic, position, department, surname_key, active FROM ' . table( 'people' ) . " $where ORDER BY surname_key, first_name, id", ARRAY_A );
}

function public_person( $person ) {
    return array(
        'id' => (int) $person['id'],
        'name' => $person['first_name'] . ' ' . $person['last_name'],
        'position' => $person['position'],
        'department' => $person['department'],
    );
}

function statistics() {
    global $wpdb;
    $people = table( 'people' );
    $progress = table( 'progress' );
    $votes = table( 'votes' );
    $rows = $wpdb->get_row( "SELECT COUNT(*) AS total,
        SUM(CASE WHEN p.completed_stage = 3 THEN 1 ELSE 0 END) AS finished,
        SUM(CASE WHEN p.completed_stage BETWEEN 1 AND 2 THEN 1 ELSE 0 END) AS started
        FROM $people e LEFT JOIN $progress p ON p.employee_id = e.id WHERE e.active = 1", ARRAY_A );
    $total = (int) $rows['total'];
    $finished = (int) $rows['finished'];
    $started = (int) $rows['started'];
    $counts = array( 1 => 0, 2 => 0, 3 => 0 );
    foreach ( $wpdb->get_results( "SELECT nomination, SUM(votes) AS count FROM $votes GROUP BY nomination", ARRAY_A ) as $row ) {
        $counts[ (int) $row['nomination'] ] = (int) $row['count'];
    }
    $sum = array_sum( $counts );
    return array(
        'total' => $total,
        'finished' => $finished,
        'started' => $started,
        'not_started' => max( 0, $total - $finished - $started ),
        'turnout' => $total ? round( 100 * $finished / $total, 1 ) : 0,
        'votes' => $sum,
        'nominations' => $counts,
        'integrity_ok' => $sum === $finished * 9 && $counts[1] === $finished * 3 && $counts[2] === $finished * 3 && $counts[3] === $finished * 3,
    );
}

function ranking( $nomination ) {
    global $wpdb;
    $people = table( 'people' );
    $votes = table( 'votes' );
    $nomination = (int) $nomination;
    if ( $nomination < 1 || $nomination > 3 ) {
        return array();
    }
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT e.id,e.first_name,e.last_name,e.position,e.department,COALESCE(v.votes,0) AS votes
        FROM $people e LEFT JOIN $votes v ON v.candidate_id=e.id AND v.nomination=%d
        WHERE e.active=1
        ORDER BY votes DESC,e.surname_key ASC,e.first_name ASC,e.id ASC", $nomination
    ), ARRAY_A );
    $finished = statistics()['finished'];
    foreach ( $rows as $i => &$row ) {
        $row['id'] = (int) $row['id'];
        $row['votes'] = (int) $row['votes'];
        $row['place'] = $i + 1;
        $row['percent'] = $finished ? round( $row['votes'] * 100 / $finished, 1 ) : 0;
    }
    unset( $row );
    return $rows;
}
