<?php
/**
 * Instagram story of each lecture, published automatically 24 hours before it ends,
 * so the story is still up while the lecture happens (it disappears when it ends).
 *
 * Volunteers attach an image to the lecture ("Story no Instagram" box). Every
 * five minutes WP-Cron looks for lectures whose time has come and publishes the
 * image as a story of @neautadesouza through the Graph API (same token as the
 * recordings). A failed story is retried twice more; after that the site
 * administrator gets an e-mail and the lecture shows the error, with a
 * "Publicar story agora" button.
 *
 * WP-Cron only runs when someone opens the site; a server cron calling
 * wp-cron.php every 5 minutes keeps the time exact.
 *
 * @package NEAS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NEAS_STORY_HOOK         = 'neas_story_check';
const NEAS_STORY_INTERVAL     = 'neas_five_minutes';
const NEAS_STORY_LEAD         = DAY_IN_SECONDS; // Published this long before the lecture ends.
const NEAS_LECTURE_DURATION   = HOUR_IN_SECONDS; // Lectures last about an hour (20h–21h, 16h30–17h30).
const NEAS_STORY_MAX_ATTEMPTS = 3;

/* -------------------------------------------------------------------------
 * Data
 * ---------------------------------------------------------------------- */

add_action(
	'init',
	function () {
		register_post_meta(
			NEAS_LECTURE_POST_TYPE,
			'neas_story_image',
			array(
				'type'              => 'integer',
				'description'       => 'Imagem do story no Instagram (ID da mídia)',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	},
	20
);

// Start of the lecture as a Unix timestamp (dates and times are in the site's time zone).
function neas_lecture_start( $post_id ) {
	$date = get_post_meta( $post_id, 'neas_date', true );
	$time = get_post_meta( $post_id, 'neas_time', true );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return 0;
	}
	if ( ! preg_match( '/^\d{2}:\d{2}$/', $time ) ) {
		$time = '20:00';
	}
	$start = date_create_immutable( $date . ' ' . $time, wp_timezone() );
	return $start ? $start->getTimestamp() : 0;
}

// "Seg, 23/11 às 20h".
function neas_story_format_time( $timestamp ) {
	$local = wp_date( 'Y-m-d H:i', $timestamp );
	return neas_weekday( substr( $local, 0, 10 ), true ) . ', ' . wp_date( 'd/m', $timestamp ) . ' às ' . neas_short_time( substr( $local, 11 ) );
}

/**
 * Situation of a lecture's story.
 *
 * @return array array( 'code' => none|scheduled|due|published|error|missed, 'label' => text ).
 */
function neas_story_state( $post_id ) {
	$image = (int) get_post_meta( $post_id, 'neas_story_image', true );
	$start = neas_lecture_start( $post_id );
	$state = get_post_meta( $post_id, 'neas_story_status', true );
	if ( 'published' === $state ) {
		return array(
			'code'  => 'published',
			'label' => 'Publicado em ' . neas_story_format_time( (int) get_post_meta( $post_id, 'neas_story_published', true ) ),
		);
	}
	if ( ! $image ) {
		return array(
			'code'  => 'none',
			'label' => 'Sem imagem',
		);
	}
	if ( $start && time() >= $start ) {
		return array(
			'code'  => 'missed',
			'label' => 'Não publicado (a palestra já começou)',
		);
	}
	if ( 'error' === $state ) {
		return array(
			'code'  => 'error',
			'label' => 'Erro: ' . get_post_meta( $post_id, 'neas_story_error', true ),
		);
	}
	$due = $start + NEAS_LECTURE_DURATION - NEAS_STORY_LEAD;
	if ( time() >= $due ) {
		return array(
			'code'  => 'due',
			'label' => 'Vai ser publicado nos próximos minutos',
		);
	}
	return array(
		'code'  => 'scheduled',
		'label' => 'Agendado para ' . neas_story_format_time( $due ),
	);
}

/* -------------------------------------------------------------------------
 * Schedule
 * ---------------------------------------------------------------------- */

add_filter(
	'cron_schedules',
	function ( $schedules ) {
		$schedules[ NEAS_STORY_INTERVAL ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => 'A cada 5 minutos',
		);
		return $schedules;
	}
);

add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( NEAS_STORY_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, NEAS_STORY_INTERVAL, NEAS_STORY_HOOK );
		}
	}
);

add_action( NEAS_STORY_HOOK, 'neas_check_stories' );
function neas_check_stories() {
	$today = current_time( 'Y-m-d' );
	$query = new WP_Query(
		array(
			'post_type'      => NEAS_LECTURE_POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			'no_found_rows'  => true,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'     => 'neas_story_image',
					'value'   => 0,
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
				array(
					'key'     => 'neas_date',
					'value'   => array( $today, gmdate( 'Y-m-d', strtotime( $today . ' +2 days' ) ) ),
					'compare' => 'BETWEEN',
					'type'    => 'DATE',
				),
			),
		)
	);
	foreach ( $query->posts as $post_id ) {
		$state = neas_story_state( $post_id );
		if ( 'due' === $state['code'] ) {
			neas_publish_story( $post_id, false );
		} elseif ( 'error' === $state['code'] && (int) get_post_meta( $post_id, 'neas_story_attempts', true ) < NEAS_STORY_MAX_ATTEMPTS ) {
			neas_publish_story( $post_id, false );
		}
	}
}

/* -------------------------------------------------------------------------
 * Publishing
 * ---------------------------------------------------------------------- */

/**
 * POST request to the Graph API.
 *
 * @return array|WP_Error Decoded response.
 */
function neas_graph_post( $path, $args ) {
	$token = get_option( NEAS_OPTION_TOKEN );
	if ( ! $token ) {
		return new WP_Error( 'neas_no_token', 'A chave de acesso do Instagram não foi configurada.' );
	}
	$response = wp_remote_post(
		NEAS_GRAPH_API . $path,
		array(
			'timeout' => 30,
			'body'    => array_merge( $args, array( 'access_token' => $token ) ),
		)
	);
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $data ) ) {
		return new WP_Error( 'neas_bad_response', 'O Instagram devolveu uma resposta inesperada.' );
	}
	if ( isset( $data['error'] ) ) {
		$message = isset( $data['error']['message'] ) ? $data['error']['message'] : 'erro desconhecido';
		return new WP_Error( 'neas_api_error', 'Erro do Instagram: ' . $message );
	}
	return $data;
}

/**
 * Public address of the image as JPEG (the only image format Instagram accepts).
 * PNG and other formats get a JPEG copy next to the original.
 *
 * @return string|WP_Error
 */
function neas_story_image_url( $attachment_id ) {
	$file = get_attached_file( $attachment_id );
	if ( ! $file || ! file_exists( $file ) ) {
		return new WP_Error( 'neas_story_no_file', 'A imagem do story não foi encontrada na biblioteca de mídia.' );
	}
	if ( 'image/jpeg' === get_post_mime_type( $attachment_id ) ) {
		return wp_get_attachment_url( $attachment_id );
	}
	$jpeg = preg_replace( '/\.[^.\/]+$/', '', $file ) . '-story.jpg';
	if ( ! file_exists( $jpeg ) ) {
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return new WP_Error( 'neas_story_convert', 'Não foi possível converter a imagem para JPG. Envie a imagem em JPG.' );
		}
		$saved = $editor->save( $jpeg, 'image/jpeg' );
		if ( is_wp_error( $saved ) ) {
			return new WP_Error( 'neas_story_convert', 'Não foi possível converter a imagem para JPG. Envie a imagem em JPG.' );
		}
	}
	$uploads = wp_get_upload_dir();
	return str_replace( wp_normalize_path( $uploads['basedir'] ), $uploads['baseurl'], wp_normalize_path( $jpeg ) );
}

/**
 * Publishes the lecture's image as a story.
 *
 * @param int  $post_id Lecture.
 * @param bool $manual  True when a person clicked "Publicar story agora" (no e-mail, no attempt limit).
 * @return true|WP_Error
 */
function neas_publish_story( $post_id, $manual ) {
	$lock = 'neas_story_lock_' . $post_id;
	if ( get_transient( $lock ) ) {
		return new WP_Error( 'neas_story_busy', 'O story já está sendo publicado. Aguarde alguns minutos.' );
	}
	if ( 'published' === get_post_meta( $post_id, 'neas_story_status', true ) ) {
		return new WP_Error( 'neas_story_done', 'O story desta palestra já foi publicado.' );
	}
	set_transient( $lock, 1, 5 * MINUTE_IN_SECONDS );
	$result = neas_send_story( (int) get_post_meta( $post_id, 'neas_story_image', true ) );
	delete_transient( $lock );

	if ( is_wp_error( $result ) ) {
		$attempts = (int) get_post_meta( $post_id, 'neas_story_attempts', true ) + 1;
		update_post_meta( $post_id, 'neas_story_status', 'error' );
		update_post_meta( $post_id, 'neas_story_error', $result->get_error_message() );
		update_post_meta( $post_id, 'neas_story_attempts', $attempts );
		if ( ! $manual && $attempts >= NEAS_STORY_MAX_ATTEMPTS ) {
			neas_story_notify_failure( $post_id, $result->get_error_message() );
		}
		return $result;
	}
	update_post_meta( $post_id, 'neas_story_status', 'published' );
	update_post_meta( $post_id, 'neas_story_published', time() );
	update_post_meta( $post_id, 'neas_story_media', $result );
	delete_post_meta( $post_id, 'neas_story_error' );
	delete_post_meta( $post_id, 'neas_story_attempts' );
	return true;
}

/**
 * Sends one image to Instagram as a story.
 *
 * @return string|WP_Error Instagram media id.
 */
function neas_send_story( $attachment_id ) {
	if ( ! $attachment_id ) {
		return new WP_Error( 'neas_story_no_image', 'A palestra não tem imagem de story.' );
	}
	$image_url = neas_story_image_url( $attachment_id );
	if ( is_wp_error( $image_url ) ) {
		return $image_url;
	}
	$account = get_option( NEAS_OPTION_ACCOUNT );
	if ( empty( $account['id'] ) ) {
		$account = neas_discover_instagram_account();
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		update_option( NEAS_OPTION_ACCOUNT, $account, false );
	}
	$container = neas_graph_post(
		$account['id'] . '/media',
		array(
			'media_type' => 'STORIES',
			'image_url'  => $image_url,
		)
	);
	if ( is_wp_error( $container ) ) {
		return $container;
	}
	// Instagram downloads the image before it can be published.
	for ( $try = 0; $try < 10; $try++ ) {
		$status = neas_graph_get( $container['id'], array( 'fields' => 'status_code,status' ) );
		if ( is_wp_error( $status ) ) {
			return $status;
		}
		if ( 'FINISHED' === $status['status_code'] ) {
			break;
		}
		if ( in_array( $status['status_code'], array( 'ERROR', 'EXPIRED' ), true ) ) {
			return new WP_Error( 'neas_story_rejected', 'O Instagram recusou a imagem (' . ( isset( $status['status'] ) ? $status['status'] : $status['status_code'] ) . '). Confira se é uma imagem JPG ou PNG em pé, de até 8 MB.' );
		}
		sleep( 3 );
	}
	if ( 'FINISHED' !== $status['status_code'] ) {
		return new WP_Error( 'neas_story_slow', 'O Instagram demorou demais para receber a imagem. O site tenta de novo em alguns minutos.' );
	}
	$published = neas_graph_post( $account['id'] . '/media_publish', array( 'creation_id' => $container['id'] ) );
	if ( is_wp_error( $published ) ) {
		return $published;
	}
	return (string) $published['id'];
}

function neas_story_notify_failure( $post_id, $error ) {
	$subject = 'Story da palestra não foi publicado: ' . get_the_title( $post_id );
	$body    = "O site não conseguiu publicar no Instagram o story da palestra \"" . get_the_title( $post_id ) . "\" ("
		. neas_story_format_time( neas_lecture_start( $post_id ) ) . ").\n\n"
		. 'Motivo: ' . $error . "\n\n"
		. "Abra a palestra no painel para tentar de novo (botão \"Publicar story agora\") ou publique o story pelo celular:\n"
		. admin_url( 'post.php?post=' . $post_id . '&action=edit' ) . "\n";
	wp_mail( get_option( 'admin_email' ), $subject, $body );
}

/* -------------------------------------------------------------------------
 * Admin: box in the lecture form, list column, "publish now"
 * ---------------------------------------------------------------------- */

add_action(
	'add_meta_boxes',
	function () {
		add_meta_box( 'neas_story', 'Story no Instagram', 'neas_render_story_meta_box', NEAS_LECTURE_POST_TYPE, 'side', 'default' );
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		$screen = get_current_screen();
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && $screen && NEAS_LECTURE_POST_TYPE === $screen->post_type ) {
			wp_enqueue_media();
		}
	}
);

function neas_render_story_meta_box( $post ) {
	wp_nonce_field( 'neas_save_story', 'neas_story_nonce' );
	$image = (int) get_post_meta( $post->ID, 'neas_story_image', true );
	$state = neas_story_state( $post->ID );
	$thumb = $image ? wp_get_attachment_image_url( $image, 'medium' ) : '';
	$now   = wp_nonce_url( admin_url( 'admin-post.php?action=neas_story_now&post=' . $post->ID ), 'neas_story_now_' . $post->ID );
	?>
	<div class="neas-story-box">
		<p class="neas-story-preview" style="<?php echo $thumb ? '' : 'display:none;'; ?>">
			<img src="<?php echo esc_url( $thumb ); ?>" alt="" style="max-width: 100%; height: auto; border-radius: 6px;">
		</p>
		<input type="hidden" name="neas_story_image" id="neas_story_image" value="<?php echo esc_attr( $image ? $image : '' ); ?>">
		<p>
			<button type="button" class="button" id="neas_story_choose"><?php echo $image ? 'Trocar imagem' : 'Escolher imagem'; ?></button>
			<button type="button" class="button-link" id="neas_story_remove" style="<?php echo $image ? '' : 'display:none;'; ?> color: #b32d2e;">Remover</button>
		</p>
		<p class="description">A imagem vai para os stories do Instagram <strong>24 horas antes do fim</strong> da palestra (cerca de 23 horas antes do início) e fica no ar até a palestra terminar. Use uma imagem em pé (1080 × 1920), em JPG ou PNG.</p>
		<p><strong>Situação:</strong> <?php echo esc_html( $state['label'] ); ?></p>
		<?php if ( $image && in_array( $state['code'], array( 'scheduled', 'due', 'error' ), true ) ) : ?>
			<p><a class="button" href="<?php echo esc_url( $now ); ?>" onclick="return confirm('Publicar o story desta palestra no Instagram agora?');">Publicar story agora</a></p>
		<?php endif; ?>
	</div>
	<script>
	( function () {
		var frame;
		var input = document.getElementById( 'neas_story_image' );
		var preview = document.querySelector( '.neas-story-preview' );
		var choose = document.getElementById( 'neas_story_choose' );
		var remove = document.getElementById( 'neas_story_remove' );
		choose.addEventListener( 'click', function () {
			if ( ! frame ) {
				frame = wp.media( { title: 'Imagem do story', button: { text: 'Usar esta imagem' }, library: { type: 'image' }, multiple: false } );
				frame.on( 'select', function () {
					var image = frame.state().get( 'selection' ).first().toJSON();
					input.value = image.id;
					preview.querySelector( 'img' ).src = ( image.sizes && image.sizes.medium ) ? image.sizes.medium.url : image.url;
					preview.style.display = '';
					remove.style.display = '';
					choose.textContent = 'Trocar imagem';
				} );
			}
			frame.open();
		} );
		remove.addEventListener( 'click', function () {
			input.value = '';
			preview.style.display = 'none';
			remove.style.display = 'none';
			choose.textContent = 'Escolher imagem';
		} );
	} )();
	</script>
	<?php
}

add_action( 'save_post_' . NEAS_LECTURE_POST_TYPE, 'neas_save_story_image' );
function neas_save_story_image( $post_id ) {
	if ( ! isset( $_POST['neas_story_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['neas_story_nonce'] ) ), 'neas_save_story' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$new = isset( $_POST['neas_story_image'] ) ? absint( $_POST['neas_story_image'] ) : 0;
	$old = (int) get_post_meta( $post_id, 'neas_story_image', true );
	if ( $new === $old ) {
		return;
	}
	if ( $new ) {
		update_post_meta( $post_id, 'neas_story_image', $new );
	} else {
		delete_post_meta( $post_id, 'neas_story_image' );
	}
	// A new image gets fresh attempts (a story already published is never posted again).
	if ( 'error' === get_post_meta( $post_id, 'neas_story_status', true ) ) {
		delete_post_meta( $post_id, 'neas_story_status' );
		delete_post_meta( $post_id, 'neas_story_error' );
		delete_post_meta( $post_id, 'neas_story_attempts' );
	}
}

add_action(
	'admin_post_neas_story_now',
	function () {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( 'Sem permissão.' );
		}
		check_admin_referer( 'neas_story_now_' . $post_id );
		$result  = neas_publish_story( $post_id, true );
		$message = is_wp_error( $result ) ? 'O story não foi publicado. ' . $result->get_error_message() : 'Story publicado no Instagram.';
		wp_safe_redirect(
			add_query_arg(
				array(
					'post'               => $post_id,
					'action'             => 'edit',
					'neas_story_message' => rawurlencode( $message ),
				),
				admin_url( 'post.php' )
			)
		);
		exit;
	}
);

add_action(
	'admin_notices',
	function () {
		if ( empty( $_GET['neas_story_message'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$message = sanitize_text_field( wp_unslash( $_GET['neas_story_message'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$class   = 0 === strpos( $message, 'Story publicado' ) ? 'notice-success' : 'notice-error';
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}
);

// "Story" column in the lecture list.
add_filter(
	'manage_' . NEAS_LECTURE_POST_TYPE . '_posts_columns',
	function ( $columns ) {
		$columns['neas_story'] = 'Story';
		return $columns;
	},
	20
);

add_action(
	'manage_' . NEAS_LECTURE_POST_TYPE . '_posts_custom_column',
	function ( $column, $post_id ) {
		if ( 'neas_story' !== $column ) {
			return;
		}
		$state  = neas_story_state( $post_id );
		$labels = array(
			'none'      => '—',
			'scheduled' => 'Agendado',
			'due'       => 'Publicando…',
			'published' => 'Publicado ✓',
			'error'     => 'Erro',
			'missed'    => 'Não publicado',
		);
		$colors = array(
			'published' => '#007017',
			'error'     => '#b32d2e',
			'missed'    => '#996800',
		);
		$style  = isset( $colors[ $state['code'] ] ) ? ' style="color:' . $colors[ $state['code'] ] . ';font-weight:600"' : '';
		echo '<span title="' . esc_attr( $state['label'] ) . '"' . $style . '>' . esc_html( $labels[ $state['code'] ] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $style is built from fixed values.
	},
	10,
	2
);
