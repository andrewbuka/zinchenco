<?php
namespace Macroeffect2026;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function title_case( $value ) {
    return mb_convert_case( mb_strtolower( clean_text( $value, 100 ), 'UTF-8' ), MB_CASE_TITLE, 'UTF-8' );
}

function identity_key( $last, $first, $patronymic ) {
    return hash( 'sha256', normalize( $last ) . '|' . normalize( $first ) . '|' . normalize( $patronymic ) );
}

function parse_docx( $path ) {
    if ( ! is_file( $path ) || filesize( $path ) > 5 * 1024 * 1024 ) {
        return new \WP_Error( 'file', 'Нужен файл DOCX размером до 5 МБ.' );
    }
    $zip = new \ZipArchive();
    if ( $zip->open( $path, \ZipArchive::RDONLY ) !== true ) {
        return new \WP_Error( 'file', 'Не удалось прочитать DOCX.' );
    }
    $stat = $zip->statName( 'word/document.xml' );
    if ( ! $stat || $stat['size'] > 12 * 1024 * 1024 ) {
        $zip->close();
        return new \WP_Error( 'file', 'В документе нет доступного списка сотрудников.' );
    }
    $xml = $zip->getFromName( 'word/document.xml' );
    $zip->close();
    if ( ! $xml ) {
        return new \WP_Error( 'file', 'Документ Word пуст.' );
    }
    $dom = new \DOMDocument();
    if ( ! @$dom->loadXML( $xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) {
        return new \WP_Error( 'file', 'XML внутри DOCX повреждён.' );
    }
    $xp = new \DOMXPath( $dom );
    $xp->registerNamespace( 'w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main' );
    $tables = $xp->query( '//w:body/w:tbl' );
    if ( ! $tables || ! $tables->length ) {
        return new \WP_Error( 'file', 'В документе не найдена таблица.' );
    }
    $entries = array();
    $departments = array();
    $warnings = array();
    $current_department = '';
    foreach ( $xp->query( './w:tr', $tables->item( 0 ) ) as $index => $tr ) {
        $cells = array();
        foreach ( $xp->query( './w:tc', $tr ) as $cell ) {
            $parts = array();
            foreach ( $xp->query( './w:p', $cell ) as $paragraph ) {
                $text = '';
                foreach ( $xp->query( './/w:t', $paragraph ) as $node ) {
                    $text .= $node->textContent;
                }
                $text = clean_text( $text );
                if ( $text !== '' ) {
                    $parts[] = $text;
                }
            }
            $cells[] = implode( ' — ', $parts );
        }
        $first = isset( $cells[0] ) ? $cells[0] : '';
        if ( preg_match( '/^\d+\.?$/u', $first ) && isset( $cells[1], $cells[2] ) && $cells[1] !== '2' ) {
            $name = preg_split( '/\s+/u', clean_text( $cells[1] ) );
            $record = array(
                'source_row' => $index + 1,
                'last_name' => isset( $name[0] ) ? title_case( $name[0] ) : '',
                'first_name' => isset( $name[1] ) ? title_case( $name[1] ) : '',
                'patronymic' => count( $name ) > 2 ? title_case( implode( ' ', array_slice( $name, 2 ) ) ) : '',
                'position' => clean_text( $cells[2] ),
                'department' => clean_text( $current_department ),
            );
            if ( ! $record['last_name'] || ! $record['first_name'] || ! $record['position'] || ! $record['department'] ) {
                $warnings[] = 'Строка ' . $record['source_row'] . ': отсутствует обязательное поле.';
            }
            $entries[] = $record;
        } elseif ( $first && ! preg_match( '/^(№|1$)/u', $first ) && ( count( $cells ) === 1 || count( array_unique( $cells ) ) === 1 ) ) {
            $current_department = clean_text( $first );
            $departments[ $current_department ] = true;
        } elseif ( $index > 1 && $first !== '1' ) {
            $warnings[] = 'Строка ' . ( $index + 1 ) . ': структуру не удалось распознать.';
        }
    }
    if ( ! $entries ) {
        return new \WP_Error( 'file', 'Сотрудники в документе не найдены.' );
    }
    $keys = array();
    $surnames = array();
    foreach ( $entries as $record ) {
        $key = identity_key( $record['last_name'], $record['first_name'], $record['patronymic'] );
        $keys[ $key ] = isset( $keys[ $key ] ) ? $keys[ $key ] + 1 : 1;
        $surname = normalize( $record['last_name'] );
        $surnames[ $surname ] = isset( $surnames[ $surname ] ) ? $surnames[ $surname ] + 1 : 1;
    }
    $duplicates = array();
    $homonyms = array();
    foreach ( $entries as $record ) {
        if ( $keys[ identity_key( $record['last_name'], $record['first_name'], $record['patronymic'] ) ] > 1 ) {
            $duplicates[] = $record['source_row'];
        }
        if ( $surnames[ normalize( $record['last_name'] ) ] > 1 ) {
            $homonyms[ $record['last_name'] ] = true;
        }
    }
    return array(
        'rows' => $entries,
        'departments' => count( $departments ),
        'duplicates' => array_values( array_unique( $duplicates ) ),
        'homonyms' => array_keys( $homonyms ),
        'warnings' => $warnings,
    );
}

function validate_employee( $input ) {
    $data = array(
        'first_name' => title_case( isset( $input['first_name'] ) ? $input['first_name'] : '' ),
        'last_name' => title_case( isset( $input['last_name'] ) ? $input['last_name'] : '' ),
        'patronymic' => title_case( isset( $input['patronymic'] ) ? $input['patronymic'] : '' ),
        'position' => clean_text( isset( $input['position'] ) ? $input['position'] : '' ),
        'department' => clean_text( isset( $input['department'] ) ? $input['department'] : '' ),
    );
    if ( ! $data['first_name'] || ! $data['last_name'] || ! $data['position'] || ! $data['department'] ) {
        return new \WP_Error( 'missing', 'Заполните фамилию, имя, должность и подразделение.' );
    }
    $data['surname_key'] = normalize( $data['last_name'] );
    $data['identity_key'] = identity_key( $data['last_name'], $data['first_name'], $data['patronymic'] );
    return $data;
}

function import_employees( $raw_rows ) {
    global $wpdb;
    if ( ! transactional_tables() || ! is_array( $raw_rows ) || count( $raw_rows ) > 1000 ) {
        return new \WP_Error( 'import', 'Не удалось начать импорт.' );
    }
    $rows = array();
    $seen = array();
    foreach ( $raw_rows as $raw ) {
        if ( ! is_array( $raw ) ) {
            return new \WP_Error( 'import', 'Некорректная строка списка.' );
        }
        $person = validate_employee( $raw );
        if ( is_wp_error( $person ) ) {
            return $person;
        }
        if ( isset( $seen[ $person['identity_key'] ] ) ) {
            return new \WP_Error( 'duplicate', 'В списке есть одинаковые ФИО. Исправьте или разберите дубликаты перед импортом.' );
        }
        $seen[ $person['identity_key'] ] = true;
        $rows[] = $person;
    }
    $people = table( 'people' );
    $progress = table( 'progress' );
    $added = 0;
    $skipped = 0;
    $wpdb->query( 'START TRANSACTION' );
    foreach ( $rows as $person ) {
        $matches = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $people WHERE identity_key=%s FOR UPDATE", $person['identity_key'] ) );
        if ( count( $matches ) > 1 ) {
            $wpdb->query( 'ROLLBACK' );
            return new \WP_Error( 'ambiguous', 'В базе есть несколько сотрудников с одинаковыми ФИО. Уточните данные вручную.' );
        }
        if ( count( $matches ) === 1 ) {
            $skipped++;
            continue;
        }
        $person['active'] = 1;
        $person['created_at'] = utc_now();
        $person['updated_at'] = utc_now();
        if ( ! $wpdb->insert( $people, $person ) ) {
            $wpdb->query( 'ROLLBACK' );
            return new \WP_Error( 'db', 'Ошибка сохранения сотрудника. Импорт отменён.' );
        }
        $id = (int) $wpdb->insert_id;
        if ( ! $wpdb->insert( $progress, array( 'employee_id' => $id, 'completed_stage' => 0 ) ) ) {
            $wpdb->query( 'ROLLBACK' );
            return new \WP_Error( 'db', 'Ошибка создания статуса сотрудника. Импорт отменён.' );
        }
        $added++;
    }
    if ( $wpdb->query( 'COMMIT' ) === false ) {
        $wpdb->query( 'ROLLBACK' );
        return new \WP_Error( 'db', 'Импорт не удалось завершить.' );
    }
    return array( 'added' => $added, 'skipped' => $skipped );
}
