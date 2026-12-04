<?php
namespace Macroeffect2026;

if ( ! defined( 'ABSPATH' ) ) { exit; }

function admin_link( $page, $args = array() ) {
    return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
}

function require_admin() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Недостаточно прав для управления премией.', '', array( 'response' => 403 ) );
    }
}

function admin_redirect( $page, $args = array() ) {
    wp_safe_redirect( admin_link( $page, $args ) );
    exit;
}

function register_admin_menu() {
    add_menu_page( 'МАКРОЭФФЕКТ — 2026', 'МАКРОЭФФЕКТ — 2026', 'manage_options',
        'mae-overview', __NAMESPACE__ . '\\page_overview', 'dashicons-awards', 28 );
    add_submenu_page( 'mae-overview', 'Общая статистика', 'Общая статистика', 'manage_options',
        'mae-overview', __NAMESPACE__ . '\\page_overview' );
    foreach ( nominations() as $id => $item ) {
        add_submenu_page( 'mae-overview', $item['title'], $item['title'], 'manage_options',
            'mae-ranking-' . $id, function () use ( $id ) { page_ranking( $id ); } );
    }
    add_submenu_page( 'mae-overview', 'Сотрудники', 'Сотрудники', 'manage_options',
        'mae-people', __NAMESPACE__ . '\\page_people' );
    add_submenu_page( 'mae-overview', 'Настройки', 'Настройки', 'manage_options',
        'mae-settings', __NAMESPACE__ . '\\page_settings' );
    add_submenu_page( 'mae-overview', 'Экспорт', 'Экспорт результатов', 'manage_options',
        'mae-export', __NAMESPACE__ . '\\page_export' );
    add_action( 'admin_enqueue_scripts', function () {
        $page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
        if ( strpos( $page, 'mae-' ) !== 0 ) { return; }
        wp_enqueue_style( 'mae-admin', MAE2026_URL . 'assets/admin.css', array(), MAE2026_VERSION );
        if ( $page === 'mae-overview' ) {
            wp_enqueue_script( 'mae-admin', MAE2026_URL . 'assets/admin.js', array(), MAE2026_VERSION, true );
            wp_add_inline_script( 'mae-admin', 'window.MAE_ADMIN=' . wp_json_encode( array(
                'url' => rest_url( 'macroeffect/v1/admin/stats' ),
                'nonce' => wp_create_nonce( 'wp_rest' ),
            ) ) . ';', 'before' );
        }
    } );
}

function register_admin_actions() {
    foreach ( array(
        'mae_preview_import' => 'handle_preview_import',
        'mae_commit_import' => 'handle_commit_import',
        'mae_save_employee' => 'handle_save_employee',
        'mae_toggle_employee' => 'handle_toggle_employee',
        'mae_save_settings' => 'handle_save_settings',
        'mae_reset' => 'handle_reset',
        'mae_export' => 'handle_export',
    ) as $action => $handler ) {
        add_action( 'admin_post_' . $action, __NAMESPACE__ . '\\' . $handler );
    }
}

function admin_open( $title ) {
    require_admin();
    echo '<div class="wrap mae-admin"><div class="mae-admin-head"><p>Институт микробиологии · Премия признания коллег</p><h1>' . esc_html( $title ) . '</h1></div>';
    if ( isset( $_GET['mae_notice'] ) ) {
        echo '<div class="notice notice-info"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['mae_notice'] ) ) ) . '</p></div>';
    }
    if ( isset( $_GET['mae_error'] ) ) {
        echo '<div class="notice notice-error"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['mae_error'] ) ) ) . '</p></div>';
    }
}

function admin_close() {
    echo '</div>';
}

function metric( $label, $value, $key = '' ) {
    echo '<div class="mae-metric"><span>' . esc_html( $label ) . '</span><strong' .
        ( $key ? ' data-mae-stat="' . esc_attr( $key ) . '"' : '' ) . '>' . esc_html( $value ) . '</strong></div>';
}

function page_overview() {
    $stats = statistics();
    admin_open( 'Общая статистика' );
    if ( ! $stats['integrity_ok'] ) {
        echo '<div class="notice notice-error"><p>Проверка целостности не пройдена: количество голосов не совпадает с числом завершённых анкет. Не исправляйте результаты без расследования.</p></div>';
    }
    echo '<div id="mae-stat-error" class="notice notice-error" hidden><p>Не удалось обновить статистику. Последние полученные данные сохранены.</p></div>';
    echo '<div class="mae-metrics">';
    metric( 'Всего сотрудников', $stats['total'], 'total' );
    metric( 'Завершили', $stats['finished'], 'finished' );
    metric( 'В процессе', $stats['started'], 'started' );
    metric( 'Не голосовали', $stats['not_started'], 'not_started' );
    metric( 'Явка', $stats['turnout'] . '%', 'turnout' );
    metric( 'Окончательных голосов', $stats['votes'], 'votes' );
    echo '</div><div class="mae-admin-card"><h2>Явка сотрудников</h2><div class="mae-admin-track"><i id="mae-turnout-bar" style="width:' . esc_attr( $stats['turnout'] ) . '%"></i></div>';
    $state_labels = array( 'open' => 'открыто', 'paused' => 'приостановлено', 'closed' => 'закрыто' );
    echo '<p>Голосование: <strong>' . esc_html( $state_labels[ voting_state() ] ) . '</strong>. Голоса незавершённых анкет не учитываются.</p>';
    echo '<button id="mae-refresh" class="button button-primary">Обновить статистику</button> <span id="mae-updated">Обновлено: ' .
        esc_html( wp_date( 'd.m.Y H:i:s', time(), new \DateTimeZone( 'Europe/Minsk' ) ) ) . '</span></div>';
    echo '<div class="mae-metrics mae-metrics-small">';
    foreach ( nominations() as $id => $item ) {
        metric( $item['title'], $stats['nominations'][$id], 'nomination-' . $id );
    }
    echo '</div><div class="mae-admin-card"><h2>Проверка голосов</h2><p>Каждый завершивший сотрудник добавляет по 3 голоса в каждую номинацию — 9 суммарно.</p>';
    echo '<strong id="mae-integrity">' . ( $stats['integrity_ok'] ? 'Проверка пройдена' : 'Обнаружено расхождение' ) . '</strong></div>';
    admin_close();
}

function page_ranking( $id ) {
    $item = nominations()[$id];
    $all = ranking( $id );
    $filter = isset( $_GET['department'] ) ? clean_text( wp_unslash( $_GET['department'] ) ) : '';
    $search = isset( $_GET['search'] ) ? clean_text( wp_unslash( $_GET['search'] ) ) : '';
    $departments = array_values( array_unique( array_column( $all, 'department' ) ) );
    sort( $departments );
    $rows = array_filter( $all, function ( $row ) use ( $filter, $search ) {
        return ( ! $filter || $row['department'] === $filter ) &&
            ( ! $search || strpos( normalize( $row['first_name'] . ' ' . $row['last_name'] . ' ' . $row['position'] . ' ' . $row['department'] ), normalize( $search ) ) !== false );
    } );
    admin_open( $item['title'] );
    echo '<p class="mae-admin-subtitle">' . esc_html( $item['subtitle'] ) . ' · ' .
        ( voting_state() === 'open' ? 'Предварительные результаты' : 'Результаты по фактическим голосам' ) . '</p>';
    echo '<div class="mae-leaders">';
    foreach ( array_slice( $all, 0, 3 ) as $leader ) {
        echo '<div class="mae-leader"><span>Место ' . esc_html( $leader['place'] ) . '</span><strong>' .
            esc_html( $leader['first_name'] . ' ' . $leader['last_name'] ) . '</strong><small>' .
            esc_html( $leader['position'] ) . '</small><b>' . esc_html( $leader['votes'] ) . ' голосов</b></div>';
    }
    echo '</div><form class="mae-filter" method="get"><input type="hidden" name="page" value="mae-ranking-' . (int) $id . '">';
    echo '<input type="search" name="search" placeholder="Поиск сотрудника" value="' . esc_attr( $search ) . '">';
    echo '<select name="department"><option value="">Все подразделения</option>';
    foreach ( $departments as $department ) {
        echo '<option value="' . esc_attr( $department ) . '"' . selected( $filter, $department, false ) . '>' . esc_html( $department ) . '</option>';
    }
    echo '</select><button class="button">Показать</button></form>';
    echo '<div class="mae-table-scroll"><table class="widefat striped"><thead><tr><th>Место</th><th>Сотрудник</th><th>Должность</th><th>Подразделение</th><th>Голоса</th><th>Доля проголосовавших</th><th>Индикатор</th></tr></thead><tbody>';
    $max = $all ? max( 1, (int) $all[0]['votes'] ) : 1;
    foreach ( $rows as $row ) {
        echo '<tr><td>' . esc_html( $row['place'] ) . '</td><td><strong>' . esc_html( $row['first_name'] . ' ' . $row['last_name'] ) .
            '</strong></td><td>' . esc_html( $row['position'] ) . '</td><td>' . esc_html( $row['department'] ) .
            '</td><td>' . esc_html( $row['votes'] ) . '</td><td>' . esc_html( $row['percent'] ) . '%</td><td><span class="mae-bar" style="width:' .
            esc_attr( round( $row['votes'] / $max * 100 ) ) . '%"></span></td></tr>';
    }
    echo '</tbody></table></div>';
    admin_close();
}

function person_status( $stage ) {
    return $stage >= 3 ? 'Завершено' : ( $stage > 0 ? 'В процессе' : 'Не голосовал' );
}

function page_people() {
    global $wpdb;
    admin_open( 'Сотрудники' );
    echo '<div class="mae-admin-card"><h2>Импорт из DOCX</h2><p>Документ обрабатывается в закрытой административной сессии. Перед импортом можно исправить строки. Файл не публикуется по URL и после чтения удаляется.</p>';
    echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mae_preview_import">';
    wp_nonce_field( 'mae_preview_import' );
    echo '<input type="file" name="docx" accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required> <button class="button button-primary">Предварительный просмотр</button></form></div>';
    if ( isset( $_GET['preview'] ) ) {
        $token = sanitize_text_field( wp_unslash( $_GET['preview'] ) );
        $preview = preg_match( '/^[a-f0-9]{32}$/', $token ) ? get_transient( 'mae26_import_' . $token ) : false;
        if ( $preview ) {
            echo '<div class="mae-admin-card"><h2>Предварительный просмотр</h2><p>Найдено сотрудников: <strong>' . count( $preview['rows'] ) .
                '</strong>; подразделений: <strong>' . (int) $preview['departments'] . '</strong>.</p>';
            echo '<p>Однофамильцы: ' . esc_html( $preview['homonyms'] ? implode( ', ', $preview['homonyms'] ) : 'не обнаружены' ) . '.</p>';
            echo '<p>Возможные дубликаты — строки: ' . esc_html( $preview['duplicates'] ? implode( ', ', $preview['duplicates'] ) : 'не обнаружены' ) . '.</p>';
            foreach ( $preview['warnings'] as $warning ) {
                echo '<p class="mae-warning">' . esc_html( $warning ) . '</p>';
            }
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mae_commit_import"><input type="hidden" name="token" value="' . esc_attr( $token ) . '">';
            wp_nonce_field( 'mae_commit_import' );
            echo '<div class="mae-table-scroll"><table class="widefat striped"><thead><tr><th>Строка</th><th>Фамилия</th><th>Имя</th><th>Отчество</th><th>Должность</th><th>Подразделение</th></tr></thead><tbody>';
            foreach ( $preview['rows'] as $i => $row ) {
                echo '<tr><td>' . (int) $row['source_row'] . '</td>';
                foreach ( array( 'last_name', 'first_name', 'patronymic', 'position', 'department' ) as $field ) {
                    echo '<td><input aria-label="' . esc_attr( $field . ' строка ' . $row['source_row'] ) . '" name="rows[' . (int) $i . '][' . esc_attr( $field ) .
                        ']" value="' . esc_attr( $row[$field] ) . '" class="mae-cell-input"></td>';
                }
                echo '</tr>';
            }
            echo '</tbody></table></div><p><button class="button button-primary" type="submit">Импортировать проверенный список</button></p></form></div>';
        }
    }
    $search = isset( $_GET['search'] ) ? clean_text( wp_unslash( $_GET['search'] ) ) : '';
    $status_filter = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '';
    $all = get_people( false );
    $active_count = count( array_filter( $all, function ( $person ) { return (int) $person['active'] === 1; } ) );
    $progress = array();
    foreach ( $wpdb->get_results( 'SELECT employee_id,completed_stage,finished_at FROM ' . table( 'progress' ), ARRAY_A ) as $row ) {
        $progress[ $row['employee_id'] ] = $row;
    }
    echo '<div class="mae-admin-card"><h2>Список сотрудников (участвуют: ' . $active_count . '; исключены: ' .
        ( count( $all ) - $active_count ) . ')</h2><p>Исключение убирает сотрудника из входа, списка кандидатов и рейтингов. Запись можно восстановить. Если сотрудник уже участвовал, получил голоса или указан в подтверждённом выборе, исключение блокируется.</p>';
    echo '<form method="get" class="mae-filter"><input type="hidden" name="page" value="mae-people">';
    echo '<input type="search" name="search" placeholder="Имя, фамилия, подразделение" value="' . esc_attr( $search ) . '"><select name="status"><option value="">Все статусы</option>';
    foreach ( array( 'none' => 'Не голосовал', 'started' => 'В процессе', 'done' => 'Завершено', 'excluded' => 'Исключён' ) as $key => $label ) {
        echo '<option value="' . esc_attr( $key ) . '"' . selected( $status_filter, $key, false ) . '>' . esc_html( $label ) . '</option>';
    }
    echo '</select><button class="button">Найти</button></form>';
    echo '<div class="mae-table-scroll"><table class="widefat striped"><thead><tr><th>ID</th><th>Имя и фамилия</th><th>Должность</th><th>Подразделение</th><th>Статус</th><th>Номинаций</th><th>Завершено</th><th>Действие</th></tr></thead><tbody>';
    foreach ( $all as $person ) {
        $stage = isset( $progress[$person['id']] ) ? (int) $progress[$person['id']]['completed_stage'] : 0;
        $status_key = ! $person['active'] ? 'excluded' : ( $stage >= 3 ? 'done' : ( $stage > 0 ? 'started' : 'none' ) );
        if ( $search && strpos( normalize( $person['first_name'] . ' ' . $person['last_name'] . ' ' . $person['department'] ), normalize( $search ) ) === false ) { continue; }
        if ( $status_filter && $status_filter !== $status_key ) { continue; }
        echo '<tr><td>' . (int) $person['id'] . '</td><td><a href="' . esc_url( admin_link( 'mae-people', array( 'edit' => $person['id'] ) ) ) . '">' .
            esc_html( $person['first_name'] . ' ' . $person['last_name'] ) . '</a></td><td>' . esc_html( $person['position'] ) . '</td><td>' .
            esc_html( $person['department'] ) . '</td><td>' . esc_html( $status_key === 'excluded' ? 'Исключён' : person_status( $stage ) ) .
            '</td><td>' . $stage . '/3</td><td>' .
            esc_html( ! empty( $progress[$person['id']]['finished_at'] ) ? $progress[$person['id']]['finished_at'] . ' UTC' : '—' ) . '</td>';
        $mode = $status_key === 'excluded' ? 'restore' : 'exclude';
        echo '<td class="mae-person-action"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) .
            '"><input type="hidden" name="action" value="mae_toggle_employee"><input type="hidden" name="employee_id" value="' .
            (int) $person['id'] . '"><input type="hidden" name="mode" value="' . esc_attr( $mode ) . '">';
        wp_nonce_field( 'mae_toggle_employee_' . (int) $person['id'] );
        echo '<button type="submit" class="button button-small"' .
            ( $mode === 'exclude' ? ' onclick="return confirm(\'Исключить сотрудника из голосования?\')"' : '' ) .
            '>' . ( $mode === 'exclude' ? 'Исключить' : 'Вернуть' ) . '</button></form></td></tr>';
    }
    echo '</tbody></table></div></div>';
    $edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
    $person = null;
    foreach ( $all as $item ) { if ( (int) $item['id'] === $edit_id ) { $person = $item; break; } }
    echo '<div class="mae-admin-card"><h2>' . ( $person ? 'Редактировать сотрудника' : 'Добавить сотрудника' ) .
        '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mae_save_employee"><input type="hidden" name="employee_id" value="' . (int) $edit_id . '">';
    wp_nonce_field( 'mae_save_employee' );
    foreach ( array( 'last_name' => 'Фамилия', 'first_name' => 'Имя', 'patronymic' => 'Отчество', 'position' => 'Должность', 'department' => 'Подразделение' ) as $field => $label ) {
        echo '<label class="mae-field">' . esc_html( $label ) . '<input name="' . esc_attr( $field ) . '" value="' .
            esc_attr( $person ? $person[$field] : '' ) . '"' . ( $field === 'patronymic' ? '' : ' required' ) . '></label>';
    }
    echo '<p><button class="button button-primary">Сохранить</button></p></form></div>';
    admin_close();
}

function page_settings() {
    $settings = settings();
    admin_open( 'Настройки' );
    echo '<div class="mae-admin-card"><h2>Управление голосованием</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) .
        '"><input type="hidden" name="action" value="mae_save_settings">';
    wp_nonce_field( 'mae_save_settings' );
    echo '<label class="mae-field">Состояние<select name="status">';
    foreach ( array( 'open' => 'Открыто', 'paused' => 'Приостановлено', 'closed' => 'Закрыто' ) as $key => $value ) {
        echo '<option value="' . $key . '"' . selected( $settings['status'], $key, false ) . '>' . $value . '</option>';
    }
    echo '</select></label><label class="mae-field">Срок окончания (Europe/Minsk)<input type="datetime-local" name="deadline" value="' .
        esc_attr( str_replace( ' ', 'T', substr( $settings['deadline'], 0, 16 ) ) ) . '" required></label>';
    echo '<label class="mae-checkbox"><input type="checkbox" name="animations" value="1"' . checked( $settings['animations'], '1', false ) . '> Декоративные анимации</label>';
    echo '<p>После указанного срока сервер закрывает приём голосов независимо от выбранного состояния. По умолчанию граница — 26 декабря 2026 года, 00:00 по Минску.</p>';
    echo '<p><button class="button button-primary">Сохранить настройки</button> <a class="button" href="' .
        esc_url( get_permalink( (int) get_option( 'mae2026_page_id' ) ) ) . '" target="_blank" rel="noopener">Открыть публичную страницу</a></p></form></div>';
    echo '<div class="mae-admin-card mae-danger"><h2>Сброс результатов</h2><p>Перед сбросом экспортируйте результаты. Сотрудники останутся в базе, но голоса, прогресс и сессии будут безвозвратно удалены.</p>';
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mae_reset">';
    wp_nonce_field( 'mae_reset' );
    echo '<label class="mae-field">Для подтверждения введите «СБРОСИТЬ РЕЗУЛЬТАТЫ»<input name="confirm_phrase" autocomplete="off" required></label>';
    echo '<button class="button button-secondary">Сбросить результаты</button></form></div>';
    admin_close();
}

function page_export() {
    admin_open( 'Экспорт результатов' );
    echo '<div class="mae-admin-card"><h2>Файлы для церемонии и Excel</h2><p>Экспорт содержит только агрегированные рейтинги. Связи между проголосовавшим сотрудником и его выбором нет.</p>';
    foreach ( array( 'all' => 'Все номинации', 1 => 'Катализатор года', 2 => 'Благоприятная среда', 3 => 'Золотой фонд института' ) as $key => $label ) {
        echo '<div class="mae-export-row"><strong>' . esc_html( $label ) . '</strong>';
        foreach ( array( 'csv' => 'CSV', 'json' => 'JSON' ) as $format => $text ) {
            $url = wp_nonce_url( add_query_arg( array( 'action' => 'mae_export', 'nomination' => $key, 'format' => $format ), admin_url( 'admin-post.php' ) ), 'mae_export' );
            echo '<a class="button" href="' . esc_url( $url ) . '">' . $text . '</a>';
        }
        echo '</div>';
    }
    echo '</div>';
    admin_close();
}

function handle_preview_import() {
    require_admin();
    check_admin_referer( 'mae_preview_import' );
    $file = isset( $_FILES['docx'] ) ? $_FILES['docx'] : null;
    if ( ! $file || $file['error'] !== UPLOAD_ERR_OK || ! is_uploaded_file( $file['tmp_name'] ) ||
        strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) !== 'docx' ) {
        admin_redirect( 'mae-people', array( 'mae_error' => 'Выберите корректный файл DOCX.' ) );
    }
    $preview = parse_docx( $file['tmp_name'] );
    @unlink( $file['tmp_name'] );
    if ( is_wp_error( $preview ) ) {
        admin_redirect( 'mae-people', array( 'mae_error' => $preview->get_error_message() ) );
    }
    $token = bin2hex( random_bytes( 16 ) );
    set_transient( 'mae26_import_' . $token, $preview, 30 * MINUTE_IN_SECONDS );
    admin_redirect( 'mae-people', array( 'preview' => $token ) );
}

function handle_commit_import() {
    require_admin();
    check_admin_referer( 'mae_commit_import' );
    $token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
    $preview = preg_match( '/^[a-f0-9]{32}$/', $token ) ? get_transient( 'mae26_import_' . $token ) : false;
    if ( ! $preview ) {
        admin_redirect( 'mae-people', array( 'mae_error' => 'Предварительный просмотр истёк. Загрузите документ снова.' ) );
    }
    $rows = isset( $_POST['rows'] ) ? wp_unslash( $_POST['rows'] ) : array();
    if ( ! is_array( $rows ) || count( $rows ) !== count( $preview['rows'] ) ) {
        admin_redirect( 'mae-people', array( 'mae_error' => 'Неполный список сотрудников.', 'preview' => $token ) );
    }
    $result = import_employees( $rows );
    if ( is_wp_error( $result ) ) {
        admin_redirect( 'mae-people', array( 'mae_error' => $result->get_error_message(), 'preview' => $token ) );
    }
    delete_transient( 'mae26_import_' . $token );
    admin_redirect( 'mae-people', array( 'mae_notice' => 'Добавлено: ' . $result['added'] . '. Уже в базе: ' . $result['skipped'] . '.' ) );
}

function handle_save_employee() {
    global $wpdb;
    require_admin();
    check_admin_referer( 'mae_save_employee' );
    $input = array();
    foreach ( array( 'first_name', 'last_name', 'patronymic', 'position', 'department' ) as $field ) {
        $input[$field] = isset( $_POST[$field] ) && is_string( $_POST[$field] ) ? wp_unslash( $_POST[$field] ) : '';
    }
    $data = validate_employee( $input );
    if ( is_wp_error( $data ) ) {
        admin_redirect( 'mae-people', array( 'mae_error' => $data->get_error_message() ) );
    }
    $id = isset( $_POST['employee_id'] ) ? absint( $_POST['employee_id'] ) : 0;
    $duplicate = $wpdb->get_var( $wpdb->prepare(
        'SELECT id FROM ' . table( 'people' ) . ' WHERE identity_key=%s AND id<>%d',
        $data['identity_key'], $id
    ) );
    if ( $duplicate ) {
        admin_redirect( 'mae-people', array( 'mae_error' => 'Сотрудник с таким ФИО уже есть в списке.' ) );
    }
    $data['updated_at'] = utc_now();
    if ( $id ) {
        if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . table( 'people' ) . ' WHERE id=%d', $id ) ) ) {
            admin_redirect( 'mae-people', array( 'mae_error' => 'Сотрудник не найден.' ) );
        }
        $ok = $wpdb->update( table( 'people' ), $data, array( 'id' => $id ) );
    } else {
        if ( ! transactional_tables() ) {
            admin_redirect( 'mae-people', array( 'mae_error' => 'База не поддерживает транзакции.' ) );
        }
        $data['active'] = 1;
        $data['created_at'] = utc_now();
        $wpdb->query( 'START TRANSACTION' );
        $ok = $wpdb->insert( table( 'people' ), $data );
        if ( $ok ) {
            $id = (int) $wpdb->insert_id;
            $ok = $wpdb->insert( table( 'progress' ), array( 'employee_id' => $id, 'completed_stage' => 0 ) );
        }
        if ( $ok && $wpdb->query( 'COMMIT' ) !== false ) {
            $ok = 1;
        } else {
            $wpdb->query( 'ROLLBACK' );
            $ok = false;
        }
    }
    admin_redirect( 'mae-people', $ok === false ? array( 'mae_error' => 'Не удалось сохранить сотрудника.' ) :
        array( 'mae_notice' => 'Сотрудник сохранён.', 'edit' => $id ) );
}

function handle_toggle_employee() {
    global $wpdb;
    require_admin();
    $id = isset( $_POST['employee_id'] ) ? absint( $_POST['employee_id'] ) : 0;
    if ( ! $id ) {
        admin_redirect( 'mae-people', array( 'mae_error' => 'Сотрудник не выбран.' ) );
    }
    check_admin_referer( 'mae_toggle_employee_' . $id );
    $mode = isset( $_POST['mode'] ) ? sanitize_key( $_POST['mode'] ) : '';
    if ( ! in_array( $mode, array( 'exclude', 'restore' ), true ) || ! transactional_tables() ) {
        admin_redirect( 'mae-people', array( 'mae_error' => 'Действие недоступно.' ) );
    }
    $people = table( 'people' );
    $progress = table( 'progress' );
    $drafts = table( 'drafts' );
    $votes = table( 'votes' );
    $sessions = table( 'sessions' );
    $fail = function ( $message ) use ( $wpdb ) {
        $wpdb->query( 'ROLLBACK' );
        admin_redirect( 'mae-people', array( 'mae_error' => $message ) );
    };
    if ( $wpdb->query( 'START TRANSACTION' ) === false ) {
        admin_redirect( 'mae-people', array( 'mae_error' => 'Не удалось начать изменение списка.' ) );
    }
    $person = $wpdb->get_row( $wpdb->prepare(
        "SELECT id,active FROM $people WHERE id=%d FOR UPDATE", $id
    ), ARRAY_A );
    if ( ! $person ) {
        $fail( 'Сотрудник не найден.' );
    }
    $desired = $mode === 'restore' ? 1 : 0;
    if ( (int) $person['active'] === $desired ) {
        $wpdb->query( 'ROLLBACK' );
        admin_redirect( 'mae-people', array( 'mae_notice' => 'Статус сотрудника уже изменён.' ) );
    }
    if ( $mode === 'exclude' ) {
        $stage = $wpdb->get_var( $wpdb->prepare(
            "SELECT completed_stage FROM $progress WHERE employee_id=%d FOR UPDATE", $id
        ) );
        if ( $stage === null || (int) $stage > 0 ) {
            $fail( 'Сотрудник уже начал голосование. Исключение заблокировано, чтобы сохранить результаты.' );
        }
        $received = $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(votes),0) FROM $votes WHERE candidate_id=%d", $id
        ) );
        if ( $wpdb->last_error || (int) $received > 0 ) {
            $fail( 'Сотрудник уже получил голоса или результаты недоступны для проверки. Исключение заблокировано.' );
        }
        $draft_rows = $wpdb->get_results( "SELECT choices FROM $drafts FOR UPDATE", ARRAY_A );
        if ( ! is_array( $draft_rows ) || $wpdb->last_error ) {
            $fail( 'Не удалось проверить незавершённые анкеты.' );
        }
        foreach ( $draft_rows as $draft ) {
            $choices = json_decode( $draft['choices'], true );
            if ( is_array( $choices ) && in_array( $id, $choices, true ) ) {
                $fail( 'Сотрудник указан в подтверждённом выборе. Исключение пока заблокировано.' );
            }
        }
    }
    $updated = $wpdb->update( $people, array( 'active' => $desired, 'updated_at' => utc_now() ),
        array( 'id' => $id ), array( '%d', '%s' ), array( '%d' ) );
    if ( $updated !== 1 || ( $mode === 'exclude' && $wpdb->delete( $sessions, array( 'employee_id' => $id ), array( '%d' ) ) === false ) ||
        $wpdb->query( 'COMMIT' ) === false ) {
        $fail( 'Не удалось изменить участие сотрудника.' );
    }
    admin_redirect( 'mae-people', array( 'mae_notice' => $mode === 'exclude' ?
        'Сотрудник исключён из голосования. Его можно вернуть кнопкой «Вернуть».' : 'Сотрудник снова участвует в голосовании.' ) );
}

function handle_save_settings() {
    require_admin();
    check_admin_referer( 'mae_save_settings' );
    $status = isset( $_POST['status'] ) ? sanitize_key( $_POST['status'] ) : '';
    $deadline = isset( $_POST['deadline'] ) ? sanitize_text_field( wp_unslash( $_POST['deadline'] ) ) : '';
    if ( ! in_array( $status, array( 'open', 'paused', 'closed' ), true ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $deadline ) ) {
        admin_redirect( 'mae-settings', array( 'mae_error' => 'Проверьте состояние и дату окончания.' ) );
    }
    $date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', str_replace( 'T', ' ', $deadline ), new \DateTimeZone( 'Europe/Minsk' ) );
    if ( ! $date || $date->format( 'Y-m-d\TH:i' ) !== $deadline ) {
        admin_redirect( 'mae-settings', array( 'mae_error' => 'Некорректная дата.' ) );
    }
    update_option( 'mae2026_settings', array(
        'status' => $status,
        'deadline' => $date->format( 'Y-m-d H:i:s' ),
        'animations' => isset( $_POST['animations'] ) ? '1' : '0',
    ), false );
    admin_redirect( 'mae-settings', array( 'mae_notice' => 'Настройки сохранены.' ) );
}

function handle_reset() {
    global $wpdb;
    require_admin();
    check_admin_referer( 'mae_reset' );
    $phrase = isset( $_POST['confirm_phrase'] ) ? trim( wp_unslash( $_POST['confirm_phrase'] ) ) : '';
    if ( $phrase !== 'СБРОСИТЬ РЕЗУЛЬТАТЫ' || ! transactional_tables() ) {
        admin_redirect( 'mae-settings', array( 'mae_error' => 'Фраза подтверждения не совпала или база не поддерживает транзакции.' ) );
    }
    $wpdb->query( 'START TRANSACTION' );
    $ok = true;
    foreach ( array( 'votes', 'drafts', 'sessions' ) as $suffix ) {
        if ( $wpdb->query( 'DELETE FROM ' . table( $suffix ) ) === false ) { $ok = false; }
    }
    if ( $wpdb->query( 'UPDATE ' . table( 'progress' ) . ' SET completed_stage=0, finished_at=NULL' ) === false ) { $ok = false; }
    if ( ! $ok || $wpdb->query( 'COMMIT' ) === false ) {
        $wpdb->query( 'ROLLBACK' );
        admin_redirect( 'mae-settings', array( 'mae_error' => 'Сброс не выполнен.' ) );
    }
    admin_redirect( 'mae-settings', array( 'mae_notice' => 'Результаты и сессии очищены. Сотрудники сохранены.' ) );
}

function csv_safe( $value ) {
    $value = (string) $value;
    return preg_match( '/^\s*[=+\-@\t\r]/u', $value ) ? "'" . $value : $value;
}

function handle_export() {
    require_admin();
    check_admin_referer( 'mae_export' );
    $format = isset( $_GET['format'] ) ? sanitize_key( $_GET['format'] ) : '';
    $scope = isset( $_GET['nomination'] ) ? sanitize_key( $_GET['nomination'] ) : 'all';
    if ( ! in_array( $format, array( 'csv', 'json' ), true ) || ! in_array( $scope, array( 'all', '1', '2', '3' ), true ) ) {
        wp_die( 'Некорректные параметры экспорта.' );
    }
    $items = array();
    foreach ( nominations() as $id => $nomination ) {
        if ( $scope !== 'all' && (int) $scope !== $id ) { continue; }
        $items[] = array( 'id' => $id, 'title' => $nomination['title'], 'ranking' => ranking( $id ) );
    }
    if ( defined( 'MAE2026_EXPORT_BUFFER' ) ) {
        while ( ob_get_level() >= MAE2026_EXPORT_BUFFER ) { ob_end_clean(); }
    }
    nocache_headers();
    header( 'Content-Disposition: attachment; filename="macroeffect-2026-' . $scope . '.' . $format . '"' );
    if ( $format === 'json' ) {
        header( 'Content-Type: application/json; charset=utf-8' );
        echo wp_json_encode( array(
            'award' => 'МАКРОЭФФЕКТ', 'year' => 2026, 'ceremony_date' => '2026-12-28',
            'nominations' => $items, 'exported_at' => utc_now() . ' UTC',
        ), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
        exit;
    }
    header( 'Content-Type: text/csv; charset=utf-8' );
    $out = fopen( 'php://output', 'w' );
    fwrite( $out, "\xEF\xBB\xBF" );
    fputcsv( $out, array( 'Номинация', 'Место', 'Имя и фамилия', 'Должность', 'Подразделение', 'Голоса', 'Процент проголосовавших' ), ';' );
    foreach ( $items as $item ) {
        foreach ( $item['ranking'] as $row ) {
            fputcsv( $out, array(
                csv_safe( $item['title'] ), $row['place'], csv_safe( $row['first_name'] . ' ' . $row['last_name'] ),
                csv_safe( $row['position'] ), csv_safe( $row['department'] ), $row['votes'], $row['percent'],
            ), ';' );
        }
    }
    fclose( $out );
    exit;
}
