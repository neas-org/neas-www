<?php
/**
 * Lecture import from the monthly schedule spreadsheet (Palestras → Importar planilha).
 *
 * Flow: upload an .xlsx/.csv file or paste rows copied from Excel → choose the
 * month tabs → review (and fix) the lectures found → confirm. A lecture that
 * already exists on the same date and time is updated instead of duplicated.
 *
 * The parsing functions (neas_import_*) do not depend on WordPress, so they can
 * be tested on their own.
 *
 * @package NEAS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NEAS_IMPORT_PAGE      = 'neas-import';
const NEAS_IMPORT_TRANSIENT = 'neas_import_';
const NEAS_IMPORT_MAX_BYTES = 5242880; // 5 MB.

/* -------------------------------------------------------------------------
 * Reading files
 * ---------------------------------------------------------------------- */

/**
 * Reads every tab of an .xlsx file.
 *
 * @return array|WP_Error|string[] Map of tab name => rows (each row is a list of cell texts), or an error message string.
 */
function neas_import_read_xlsx( $path ) {
	if ( ! class_exists( 'ZipArchive' ) ) {
		return 'O servidor não consegue abrir arquivos .xlsx. Salve a planilha como CSV ou copie e cole as linhas.';
	}
	$zip = new ZipArchive();
	if ( true !== $zip->open( $path ) ) {
		return 'Não foi possível abrir o arquivo. Confira se é uma planilha do Excel (.xlsx).';
	}
	$shared = array();
	$xml    = $zip->getFromName( 'xl/sharedStrings.xml' );
	if ( false !== $xml ) {
		$doc = neas_import_xml( $xml );
		if ( $doc ) {
			foreach ( $doc->getElementsByTagName( 'si' ) as $si ) {
				$shared[] = neas_import_xml_text( $si );
			}
		}
	}
	$workbook = neas_import_xml( (string) $zip->getFromName( 'xl/workbook.xml' ) );
	$rels     = neas_import_xml( (string) $zip->getFromName( 'xl/_rels/workbook.xml.rels' ) );
	if ( ! $workbook || ! $rels ) {
		$zip->close();
		return 'O arquivo não parece ser uma planilha do Excel (.xlsx).';
	}
	$targets = array();
	foreach ( $rels->getElementsByTagName( 'Relationship' ) as $rel ) {
		$target = ltrim( $rel->getAttribute( 'Target' ), '/' );
		if ( 0 !== strpos( $target, 'xl/' ) ) {
			$target = 'xl/' . $target;
		}
		$targets[ $rel->getAttribute( 'Id' ) ] = $target;
	}
	$sheets = array();
	foreach ( $workbook->getElementsByTagName( 'sheet' ) as $sheet ) {
		$rel_id = $sheet->getAttributeNS( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id' );
		if ( ! isset( $targets[ $rel_id ] ) ) {
			continue;
		}
		$content = $zip->getFromName( $targets[ $rel_id ] );
		$doc     = false === $content ? null : neas_import_xml( $content );
		if ( $doc ) {
			$sheets[ trim( $sheet->getAttribute( 'name' ) ) ] = neas_import_sheet_rows( $doc, $shared );
		}
	}
	$zip->close();
	return $sheets ? $sheets : 'Nenhuma aba encontrada na planilha.';
}

function neas_import_xml( $xml ) {
	if ( '' === $xml ) {
		return null;
	}
	$doc      = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$ok       = $doc->loadXML( $xml, LIBXML_NONET );
	libxml_use_internal_errors( $previous );
	return $ok ? $doc : null;
}

// Text of a shared string or inline string, ignoring phonetic hints.
function neas_import_xml_text( $node ) {
	$text = '';
	foreach ( $node->getElementsByTagName( 't' ) as $t ) {
		if ( 'rPh' !== $t->parentNode->localName ) {
			$text .= $t->textContent;
		}
	}
	return $text;
}

function neas_import_sheet_rows( $doc, $shared ) {
	$rows = array();
	foreach ( $doc->getElementsByTagName( 'row' ) as $row ) {
		$cells = array();
		foreach ( $row->getElementsByTagName( 'c' ) as $cell ) {
			if ( ! preg_match( '/^([A-Z]+)/', $cell->getAttribute( 'r' ), $match ) ) {
				continue;
			}
			$type  = $cell->getAttribute( 't' );
			$value = '';
			if ( 'inlineStr' === $type ) {
				$value = neas_import_xml_text( $cell );
			} else {
				$v = $cell->getElementsByTagName( 'v' )->item( 0 );
				if ( $v ) {
					$value = $v->textContent;
					if ( 's' === $type ) {
						$value = isset( $shared[ (int) $value ] ) ? $shared[ (int) $value ] : '';
					}
				}
			}
			$cells[ neas_import_column_index( $match[1] ) ] = $value;
		}
		if ( $cells ) {
			$list = array_fill( 0, max( array_keys( $cells ) ) + 1, '' );
			foreach ( $cells as $index => $value ) {
				$list[ $index ] = $value;
			}
			$rows[] = $list;
		} else {
			$rows[] = array();
		}
	}
	return $rows;
}

function neas_import_column_index( $letters ) {
	$index = 0;
	foreach ( str_split( $letters ) as $letter ) {
		$index = $index * 26 + ( ord( $letter ) - 64 );
	}
	return $index - 1;
}

// Rows of a CSV file or of text pasted from Excel (tab separated).
function neas_import_read_text( $text ) {
	if ( ! preg_match( '//u', $text ) ) {
		$text = mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' ); // Excel CSV on Windows.
	}
	$text  = preg_replace( '/^\xEF\xBB\xBF/', '', $text );
	$lines = preg_split( '/\r\n|\r|\n/', $text );
	$first = '';
	foreach ( $lines as $line ) {
		if ( '' !== trim( $line ) ) {
			$first = $line;
			break;
		}
	}
	$separator = "\t";
	if ( false === strpos( $first, "\t" ) ) {
		$separator = substr_count( $first, ';' ) >= substr_count( $first, ',' ) ? ';' : ',';
	}
	$rows = array();
	foreach ( $lines as $line ) {
		$rows[] = "\t" === $separator ? explode( "\t", $line ) : str_getcsv( $line, $separator );
	}
	return $rows;
}

/* -------------------------------------------------------------------------
 * Understanding a schedule tab
 * ---------------------------------------------------------------------- */

function neas_import_month_names() {
	return array( 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro' );
}

function neas_import_clean( $text ) {
	$text = str_replace( "\xC2\xA0", ' ', (string) $text );
	return trim( preg_replace( '/\s+/u', ' ', $text ) );
}

function neas_import_lower( $text ) {
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
}

/**
 * Month and year of a tab: from a title such as "PROGRAMAÇÃO … NOVEMBRO 2026",
 * otherwise from a tab name such as "Nov26".
 *
 * @return int[]|null array( year, month ) or null.
 */
function neas_import_detect_month( $rows, $sheet_name ) {
	$names = neas_import_month_names();
	foreach ( array_slice( $rows, 0, 5 ) as $row ) {
		foreach ( $row as $cell ) {
			$cell = neas_import_lower( neas_import_clean( $cell ) );
			if ( preg_match( '/(' . implode( '|', $names ) . ')\D{0,12}?(20\d\d)/u', $cell, $match ) ) {
				return array( (int) $match[2], array_search( $match[1], $names, true ) + 1 );
			}
		}
	}
	$short = array( 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez' );
	if ( preg_match( '/^(' . implode( '|', $short ) . ')\D{0,3}(\d{2})\b/u', neas_import_lower( neas_import_clean( $sheet_name ) ), $match ) ) {
		return array( 2000 + (int) $match[2], array_search( $match[1], $short, true ) + 1 );
	}
	return null;
}

// True for tab names of a monthly schedule ("Nov26", "Dez26"), not for "Nov26_Conto".
function neas_import_is_month_tab( $sheet_name ) {
	return (bool) preg_match( '/^(jan|fev|mar|abr|mai|jun|jul|ago|set|out|nov|dez)\d{2}$/iu', neas_import_clean( $sheet_name ) );
}

// "Katia Gomes FEP" → "Katia Gomes (FEP)".
function neas_import_format_speaker( $speaker ) {
	$speaker = neas_import_clean( $speaker );
	if ( preg_match( '/^(.*\p{Ll}.*?)\s+(\p{Lu}{2,}(?:\s+E\s+\p{Lu}{2,})?)$/u', $speaker, $match ) ) {
		$speaker = $match[1] . ' (' . $match[2] . ')';
	}
	return $speaker;
}

// Adds the institution written on the line below the speaker's name.
function neas_import_add_institution( $speaker, $institution ) {
	$institution = neas_import_clean( $institution );
	if ( '' === $institution || 'neas' === neas_import_lower( $institution ) ) {
		return $speaker;
	}
	if ( '(' !== substr( $institution, 0, 1 ) ) {
		$institution = '(' . $institution . ')';
	}
	return $speaker . ' ' . $institution;
}

/**
 * Lectures found in one tab.
 *
 * @param array    $rows       Rows of cell texts.
 * @param string   $sheet_name Tab name (used to find the month when there is no title).
 * @param int[]    $fallback   array( year, month ) to use when the tab does not say it.
 * @return array array( 'lectures' => [...], 'error' => string ).
 */
function neas_import_parse_sheet( $rows, $sheet_name, $fallback = null ) {
	$month = neas_import_detect_month( $rows, $sheet_name );
	if ( ! $month ) {
		$month = $fallback;
	}
	$header = null;
	foreach ( $rows as $index => $row ) {
		foreach ( $row as $col => $cell ) {
			if ( preg_match( '/^(dt\s*\/\s*hr|data)\b/u', neas_import_lower( neas_import_clean( $cell ) ) ) ) {
				$header = array( 'row' => $index, 'date' => $col );
				break 2;
			}
		}
	}
	if ( null === $header ) {
		return array(
			'lectures' => array(),
			'error'    => 'Não achei a linha de cabeçalho (com "DT / HR").',
		);
	}
	// Only the first block of columns: some tabs repeat the table on the right for attendance.
	$header_row = $rows[ $header['row'] ];
	$speaker    = null;
	$topic      = null;
	$reference  = null;
	foreach ( $header_row as $col => $cell ) {
		if ( $col <= $header['date'] ) {
			continue;
		}
		$name = neas_import_lower( neas_import_clean( $cell ) );
		if ( preg_match( '/^(dt\s*\/\s*hr|data)\b/u', $name ) ) {
			break;
		}
		if ( null === $speaker && false !== strpos( $name, 'expositor' ) ) {
			$speaker = $col;
		} elseif ( null === $topic && preg_match( '/t[íi]tulo/u', $name ) ) {
			$topic = $col;
		} elseif ( null === $reference && false !== strpos( $name, 'tema' ) ) {
			$reference = $col;
		}
	}
	if ( null === $topic ) {
		$topic = $reference;
	}
	if ( null === $speaker || null === $topic ) {
		return array(
			'lectures' => array(),
			'error'    => 'Não achei as colunas "EXPOSITORES" e "TÍTULO".',
		);
	}
	if ( ! $month ) {
		return array(
			'lectures' => array(),
			'error'    => 'Não consegui descobrir o mês e o ano desta aba.',
		);
	}

	$weekdays = array( 'dom' => 0, 'seg' => 1, 'ter' => 2, 'qua' => 3, 'qui' => 4, 'sex' => 5, 'sab' => 6, 'sáb' => 6 );
	$lectures = array();
	$cell     = function ( $row, $col ) {
		return isset( $row[ $col ] ) ? neas_import_clean( $row[ $col ] ) : '';
	};
	foreach ( array_slice( $rows, $header['row'] + 1 ) as $row ) {
		$when = $cell( $row, $header['date'] );
		if ( preg_match( '/^(\d{1,2})(?:[\/.](\d{1,2}))?\s*(\p{L}{3})?\.?\s*(\d{1,2})\s*[hH:]\s*(\d{2})?/u', $when, $match ) ) {
			$day        = (int) $match[1];
			$month_part = '' !== $match[2] ? (int) $match[2] : $month[1];
			$date       = sprintf( '%04d-%02d-%02d', $month[0], $month_part, $day );
			$issues     = array();
			if ( ! checkdate( $month_part, $day, $month[0] ) ) {
				$issues[] = 'Data inválida';
			} elseif ( '' !== $match[3] ) {
				$written = neas_import_lower( $match[3] );
				$actual  = (int) gmdate( 'w', strtotime( $date . ' 12:00:00 UTC' ) );
				if ( isset( $weekdays[ $written ] ) && $weekdays[ $written ] !== $actual ) {
					$issues[] = 'O dia da semana na planilha (' . strtoupper( $match[3] ) . ') não bate com a data';
				}
			}
			$topic_text = trim( $cell( $row, $topic ) );
			$name       = neas_import_format_speaker( $cell( $row, $speaker ) );
			if ( '' === $topic_text ) {
				$issues[] = 'Sem título (se for de uma semana especial, marque também a aba dela, ex.: "SemanaKardec")';
			}
			$lectures[] = array(
				'date'    => $date,
				'time'    => sprintf( '%02d:%02d', (int) $match[4], isset( $match[5] ) && '' !== $match[5] ? (int) $match[5] : 0 ),
				'topic'   => $topic_text,
				'speaker' => $name,
				'issues'  => $issues,
				'sheet'   => $sheet_name,
			);
		} elseif ( '' === $when && $lectures && '' !== $cell( $row, $speaker ) && '' === $cell( $row, $topic ) ) {
			// Line below a lecture: the institution ("FEP", "UNILUZ"), or the speaker when the lecture line has none.
			$last = count( $lectures ) - 1;
			if ( '' === $lectures[ $last ]['speaker'] ) {
				$lectures[ $last ]['speaker'] = neas_import_format_speaker( $cell( $row, $speaker ) );
			} else {
				$lectures[ $last ]['speaker'] = neas_import_add_institution( $lectures[ $last ]['speaker'], $cell( $row, $speaker ) );
			}
		}
	}
	return array(
		'lectures' => $lectures,
		'error'    => $lectures ? '' : 'Nenhuma palestra encontrada nesta aba.',
	);
}

/* -------------------------------------------------------------------------
 * Admin page
 * ---------------------------------------------------------------------- */

add_action(
	'admin_menu',
	function () {
		add_submenu_page(
			'edit.php?post_type=' . NEAS_LECTURE_POST_TYPE,
			'Importar palestras da planilha',
			'Importar planilha',
			'edit_posts',
			NEAS_IMPORT_PAGE,
			'neas_render_import_page'
		);
	}
);

function neas_import_page_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => NEAS_IMPORT_PAGE ), $args ), admin_url( 'edit.php?post_type=' . NEAS_LECTURE_POST_TYPE ) );
}

function neas_import_transient_key() {
	return NEAS_IMPORT_TRANSIENT . get_current_user_id();
}

// Step 1 → 2: read the file or the pasted text and keep its tabs for an hour.
add_action( 'admin_post_neas_import_read', 'neas_handle_import_read' );
function neas_handle_import_read() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( 'Sem permissão.' );
	}
	check_admin_referer( 'neas_import_read' );
	$sheets = 'Envie a planilha ou cole as linhas copiadas do Excel.';
	$pasted = isset( $_POST['neas_paste'] ) ? (string) wp_unslash( $_POST['neas_paste'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- raw spreadsheet text, cleaned when parsed.
	if ( ! empty( $_FILES['neas_file']['tmp_name'] ) && is_uploaded_file( $_FILES['neas_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$file = $_FILES['neas_file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$ext  = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		if ( $file['size'] > NEAS_IMPORT_MAX_BYTES ) {
			$sheets = 'O arquivo é grande demais (máximo de 5 MB).';
		} elseif ( 'xlsx' === $ext ) {
			$sheets = neas_import_read_xlsx( $file['tmp_name'] );
		} elseif ( 'csv' === $ext || 'txt' === $ext ) {
			$sheets = array( preg_replace( '/\.[^.]+$/', '', sanitize_file_name( $file['name'] ) ) => neas_import_read_text( (string) file_get_contents( $file['tmp_name'] ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		} else {
			$sheets = 'Envie um arquivo .xlsx (Excel) ou .csv.';
		}
	} elseif ( '' !== trim( $pasted ) ) {
		$sheets = array( 'Linhas coladas' => neas_import_read_text( $pasted ) );
	}
	if ( is_string( $sheets ) ) {
		wp_safe_redirect( neas_import_page_url( array( 'neas_error' => rawurlencode( $sheets ) ) ) );
		exit;
	}
	$fallback = array(
		isset( $_POST['neas_year'] ) ? (int) $_POST['neas_year'] : (int) current_time( 'Y' ),
		isset( $_POST['neas_month'] ) ? (int) $_POST['neas_month'] : (int) current_time( 'n' ),
	);
	set_transient(
		neas_import_transient_key(),
		array(
			'sheets'   => $sheets,
			'fallback' => $fallback,
		),
		HOUR_IN_SECONDS
	);
	wp_safe_redirect( neas_import_page_url( array( 'step' => 'review' ) ) );
	exit;
}

// Step 3: create or update the selected lectures.
add_action( 'admin_post_neas_import_save', 'neas_handle_import_save' );
function neas_handle_import_save() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( 'Sem permissão.' );
	}
	check_admin_referer( 'neas_import_save' );
	$rows    = isset( $_POST['neas_rows'] ) && is_array( $_POST['neas_rows'] ) ? wp_unslash( $_POST['neas_rows'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each field is sanitized below.
	$created = 0;
	$updated = 0;
	foreach ( $rows as $row ) {
		if ( empty( $row['import'] ) ) {
			continue;
		}
		$date    = isset( $row['date'] ) ? sanitize_text_field( $row['date'] ) : '';
		$time    = isset( $row['time'] ) ? sanitize_text_field( $row['time'] ) : '';
		$topic   = isset( $row['topic'] ) ? sanitize_text_field( $row['topic'] ) : '';
		$speaker = isset( $row['speaker'] ) ? sanitize_text_field( $row['speaker'] ) : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! preg_match( '/^\d{2}:\d{2}$/', $time ) || '' === $topic ) {
			continue;
		}
		$existing = neas_import_find_lecture( $date, $time );
		if ( $existing ) {
			if ( $existing->post_title !== $topic ) {
				wp_update_post(
					array(
						'ID'         => $existing->ID,
						'post_title' => $topic,
					)
				);
			}
			update_post_meta( $existing->ID, 'neas_speaker', $speaker );
			++$updated;
		} else {
			$post_id = wp_insert_post(
				array(
					'post_type'   => NEAS_LECTURE_POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => $topic,
				)
			);
			if ( $post_id && ! is_wp_error( $post_id ) ) {
				update_post_meta( $post_id, 'neas_date', $date );
				update_post_meta( $post_id, 'neas_time', $time );
				update_post_meta( $post_id, 'neas_speaker', $speaker );
				++$created;
			}
		}
	}
	delete_transient( neas_import_transient_key() );
	$message = sprintf( 'Pronto: %d palestra(s) cadastrada(s) e %d atualizada(s).', $created, $updated );
	wp_safe_redirect(
		add_query_arg(
			array(
				'post_type'    => NEAS_LECTURE_POST_TYPE,
				'neas_message' => rawurlencode( $message ),
			),
			admin_url( 'edit.php' )
		)
	);
	exit;
}

function neas_import_find_lecture( $date, $time ) {
	$posts = get_posts(
		array(
			'post_type'      => NEAS_LECTURE_POST_TYPE,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => 1,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'   => 'neas_date',
					'value' => $date,
				),
				array(
					'key'   => 'neas_time',
					'value' => $time,
				),
			),
		)
	);
	return $posts ? $posts[0] : null;
}

// Message after an import, on the lecture list.
add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . NEAS_LECTURE_POST_TYPE !== $screen->id || empty( $_GET['neas_message'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['neas_message'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
	}
);

function neas_render_import_page() {
	$error = isset( $_GET['neas_error'] ) ? sanitize_text_field( wp_unslash( $_GET['neas_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$step  = isset( $_GET['step'] ) ? sanitize_key( $_GET['step'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$data  = 'review' === $step ? get_transient( neas_import_transient_key() ) : false;
	?>
	<div class="wrap">
		<h1>Importar palestras da planilha</h1>
		<style>
			.neas-import-box { background: #fff; border: 1px solid #dcdcde; border-radius: 8px; padding: 16px 20px; margin: 16px 0; max-width: 1100px; }
			.neas-import-box h2 { margin-top: 0; }
			.neas-import-tabs label { display: inline-block; margin: 0 16px 8px 0; }
			.neas-import-table { width: 100%; border-collapse: collapse; }
			.neas-import-table th, .neas-import-table td { text-align: left; padding: 6px 8px; border-bottom: 1px solid #f0f0f1; vertical-align: top; }
			.neas-import-table input[type=text] { width: 100%; }
			.neas-import-table input.neas-time { width: 80px; }
			.neas-import-status { font-weight: 600; white-space: nowrap; }
			.neas-status-new { color: #007017; } .neas-status-update { color: #996800; } .neas-status-same, .neas-status-past { color: #646970; } .neas-status-error { color: #b32d2e; }
			.neas-import-issue { color: #b32d2e; display: block; font-size: 12px; }
		</style>
		<?php if ( $error ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
		<?php endif; ?>

		<?php if ( 'review' === $step && ! $data ) : ?>
			<div class="notice notice-warning"><p>A planilha enviada expirou (ela fica guardada por uma hora). Envie de novo.</p></div>
		<?php endif; ?>

		<?php
		if ( $data ) {
			neas_render_import_review( $data );
		} else {
			neas_render_import_upload();
		}
		?>
	</div>
	<?php
}

function neas_render_import_upload() {
	$names = neas_import_month_names();
	$year  = (int) current_time( 'Y' );
	$month = (int) current_time( 'n' );
	?>
	<p>Envie a planilha da programação. Você vai poder escolher as abas dos meses, conferir as palestras e corrigir o que precisar antes de cadastrar. Palestras já cadastradas no mesmo dia e horário são atualizadas, não duplicadas.</p>
	<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="neas_import_read">
		<?php wp_nonce_field( 'neas_import_read' ); ?>
		<div class="neas-import-box">
			<h2>1. Envie a planilha</h2>
			<p><input type="file" name="neas_file" accept=".xlsx,.csv"></p>
			<p class="description">Arquivo do Excel (.xlsx) com as abas dos meses (ex.: "Nov26", "Dez26"), ou um arquivo .csv.</p>
		</div>
		<div class="neas-import-box">
			<h2>…ou cole as linhas</h2>
			<p>No Excel, selecione as linhas da programação (com o cabeçalho "DT / HR", "EXPOSITORES", "TÍTULO"), copie e cole aqui:</p>
			<textarea name="neas_paste" rows="8" style="width: 100%; font-family: monospace;"></textarea>
			<p>
				Mês dessas palestras (se não estiver escrito nas linhas):
				<select name="neas_month">
					<?php foreach ( $names as $index => $name ) : ?>
						<option value="<?php echo esc_attr( $index + 1 ); ?>" <?php selected( $month, $index + 1 ); ?>><?php echo esc_html( ucfirst( $name ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="number" name="neas_year" value="<?php echo esc_attr( $year ); ?>" min="2020" max="2100" style="width: 90px;">
			</p>
		</div>
		<?php submit_button( 'Ler planilha' ); ?>
	</form>
	<?php
}

function neas_render_import_review( $data ) {
	$sheets   = $data['sheets'];
	$names    = array_keys( $sheets );
	$selected = isset( $_GET['tabs'] ) && is_array( $_GET['tabs'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_GET['tabs'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification
	if ( null === $selected ) {
		// By default: the tabs of this month and the next ones.
		$selected = array();
		$current  = (int) current_time( 'Y' ) * 12 + (int) current_time( 'n' );
		foreach ( $sheets as $name => $rows ) {
			$month = neas_import_detect_month( $rows, $name );
			if ( ( 1 === count( $sheets ) ) || ( neas_import_is_month_tab( $name ) && $month && $month[0] * 12 + $month[1] >= $current ) ) {
				$selected[] = $name;
			}
		}
	}
	$selected = array_values( array_intersect( $names, $selected ) );
	?>
	<?php if ( count( $sheets ) > 1 ) : ?>
		<form method="get" class="neas-import-box">
			<input type="hidden" name="post_type" value="<?php echo esc_attr( NEAS_LECTURE_POST_TYPE ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( NEAS_IMPORT_PAGE ); ?>">
			<input type="hidden" name="step" value="review">
			<h2>2. Escolha as abas</h2>
			<div class="neas-import-tabs">
				<?php foreach ( $names as $name ) : ?>
					<?php if ( neas_import_is_month_tab( $name ) || in_array( $name, $selected, true ) ) : ?>
						<label><input type="checkbox" name="tabs[]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, $selected, true ) ); ?>> <?php echo esc_html( $name ); ?></label>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
			<details><summary>Outras abas</summary>
				<div class="neas-import-tabs" style="margin-top: 8px;">
					<?php foreach ( $names as $name ) : ?>
						<?php if ( ! neas_import_is_month_tab( $name ) && ! in_array( $name, $selected, true ) ) : ?>
							<label><input type="checkbox" name="tabs[]" value="<?php echo esc_attr( $name ); ?>"> <?php echo esc_html( $name ); ?></label>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
			</details>
			<p><button class="button">Mostrar palestras dessas abas</button></p>
		</form>
	<?php endif; ?>

	<?php
	$lectures = array();
	$messages = array();
	foreach ( $selected as $name ) {
		$result = neas_import_parse_sheet( $sheets[ $name ], $name, $data['fallback'] );
		if ( $result['error'] ) {
			$messages[] = $name . ': ' . $result['error'];
		}
		foreach ( $result['lectures'] as $lecture ) {
			$lectures[ $lecture['date'] . ' ' . $lecture['time'] ] = $lecture; // A later tab wins on the same date and time.
		}
	}
	ksort( $lectures );
	$today = current_time( 'Y-m-d' );
	?>
	<?php foreach ( $messages as $message ) : ?>
		<div class="notice notice-warning inline"><p><?php echo esc_html( $message ); ?></p></div>
	<?php endforeach; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="neas-import-box">
		<input type="hidden" name="action" value="neas_import_save">
		<?php wp_nonce_field( 'neas_import_save' ); ?>
		<h2><?php echo count( $sheets ) > 1 ? '3.' : '2.'; ?> Confira as palestras</h2>
		<?php if ( ! $lectures ) : ?>
			<p>Nenhuma palestra para mostrar. Escolha outra aba ou <a href="<?php echo esc_url( neas_import_page_url() ); ?>">envie outra planilha</a>.</p>
		<?php else : ?>
			<p>Marque as palestras que devem entrar no site. Dá para corrigir o tema e o expositor aqui mesmo. Palestras de datas que já passaram vêm desmarcadas.</p>
			<table class="neas-import-table">
				<thead><tr><th></th><th>Data</th><th>Horário</th><th>Tema</th><th>Expositor(a)</th><th>Situação</th></tr></thead>
				<tbody>
				<?php
				$index = 0;
				foreach ( $lectures as $lecture ) :
					$existing = neas_import_find_lecture( $lecture['date'], $lecture['time'] );
					$same     = $existing && $existing->post_title === $lecture['topic'] && get_post_meta( $existing->ID, 'neas_speaker', true ) === $lecture['speaker'];
					if ( $lecture['issues'] && in_array( 'Data inválida', $lecture['issues'], true ) ) {
						$status = array( 'error', 'Com erro' );
					} elseif ( $lecture['date'] < $today ) {
						$status = array( 'past', 'Já passou' );
					} elseif ( $same ) {
						$status = array( 'same', 'Já cadastrada' );
					} elseif ( $existing ) {
						$status = array( 'update', 'Vai atualizar' );
					} else {
						$status = array( 'new', 'Nova' );
					}
					$checked = in_array( $status[0], array( 'new', 'update' ), true ) && '' !== $lecture['topic'];
					$field   = 'neas_rows[' . $index . ']';
					?>
					<tr>
						<td><input type="checkbox" name="<?php echo esc_attr( $field ); ?>[import]" value="1" <?php checked( $checked ); ?> <?php disabled( 'error' === $status[0] ); ?>></td>
						<td style="white-space: nowrap;">
							<?php echo esc_html( neas_weekday( $lecture['date'], true ) . ', ' . mysql2date( 'd/m/Y', $lecture['date'] ) ); ?>
							<input type="hidden" name="<?php echo esc_attr( $field ); ?>[date]" value="<?php echo esc_attr( $lecture['date'] ); ?>">
						</td>
						<td><input type="time" class="neas-time" name="<?php echo esc_attr( $field ); ?>[time]" value="<?php echo esc_attr( $lecture['time'] ); ?>" readonly></td>
						<td><input type="text" name="<?php echo esc_attr( $field ); ?>[topic]" value="<?php echo esc_attr( $lecture['topic'] ); ?>"></td>
						<td><input type="text" name="<?php echo esc_attr( $field ); ?>[speaker]" value="<?php echo esc_attr( $lecture['speaker'] ); ?>"></td>
						<td>
							<span class="neas-import-status neas-status-<?php echo esc_attr( $status[0] ); ?>"><?php echo esc_html( $status[1] ); ?></span>
							<?php if ( 'update' === $status[0] ) : ?>
								<span class="description" style="display: block; font-size: 12px;">Hoje: <?php echo esc_html( $existing->post_title . ' — ' . get_post_meta( $existing->ID, 'neas_speaker', true ) ); ?></span>
							<?php endif; ?>
							<?php foreach ( $lecture['issues'] as $issue ) : ?>
								<span class="neas-import-issue"><?php echo esc_html( $issue ); ?></span>
							<?php endforeach; ?>
						</td>
					</tr>
					<?php
					++$index;
				endforeach;
				?>
				</tbody>
			</table>
			<?php submit_button( 'Cadastrar palestras marcadas' ); ?>
		<?php endif; ?>
		<p><a href="<?php echo esc_url( neas_import_page_url() ); ?>">← Enviar outra planilha</a></p>
	</form>
	<?php
}
