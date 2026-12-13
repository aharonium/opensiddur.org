<?php
/**
 * Public side: [opensiddur_task_request] form and [opensiddur_tasks] list.
 */

defined( 'ABSPATH' ) || exit;

class OST_Frontend {

	const MAX_PENDING  = 500;  // Refuse new requests if this many await review (flood guard).
	const RATE_LIMIT   = 5;    // Submissions per hour per visitor.
	const MIN_SECONDS  = 4;    // Faster than this is treated as a bot.

	public static function init(): void {
		add_shortcode( 'opensiddur_tasks', array( __CLASS__, 'shortcode_list' ) );
		add_shortcode( 'opensiddur_task_request', array( __CLASS__, 'shortcode_form' ) );
		add_action( 'admin_post_nopriv_ost_submit_request', array( __CLASS__, 'handle_submit' ) );
		add_action( 'admin_post_ost_submit_request', array( __CLASS__, 'handle_submit' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	public static function register_assets(): void {
		wp_register_style( 'ost-frontend', OST_URL . 'assets/frontend.css', array(), OST_VERSION );
		wp_register_script( 'ost-frontend', OST_URL . 'assets/frontend.js', array(), OST_VERSION, true );
		if ( defined( 'OPENSIDDUR_TURNSTILE_SITE_KEY' ) ) {
			wp_register_script( 'cf-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}
	}

	protected static function enqueue(): void {
		wp_enqueue_style( 'ost-frontend' );
		wp_enqueue_script( 'ost-frontend' );
	}

	/* ---------------------------------------------------------------------
	 * Task list
	 * ------------------------------------------------------------------ */

	public static function shortcode_list( $atts ): string {
		$atts = shortcode_atts(
			array(
				'status'       => 'active', // active | queued | in_progress | stalled | done | declined | all
				'category'     => '',
				'show_filters' => 'yes',
				'empty'        => '',
			),
			$atts,
			'opensiddur_tasks'
		);
		self::enqueue();

		$status = sanitize_key( $atts['status'] );
		$cats   = array_filter( array_map( 'sanitize_title', explode( ',', $atts['category'] ) ) );
		$tasks  = array_filter(
			OST_Store::sort_by_order( OST_Store::read( OST_Store::TASKS )['tasks'] ),
			function ( $t ) use ( $status, $cats ) {
				if ( empty( $t['visible'] ) ) {
					return false;
				}
				if ( 'active' === $status && ! OST_Store::is_active( $t ) ) {
					return false;
				}
				if ( 'active' !== $status && 'all' !== $status && $t['status'] !== $status ) {
					return false;
				}
				return ! $cats || in_array( $t['category'] ?? '', $cats, true );
			}
		);
		$tasks = array_values( $tasks );

		$done_view    = 'done' === $status;
		$active_view  = in_array( $status, array( 'active', 'queued', 'in_progress', 'stalled' ), true );
		$request_page = get_option( 'ost_request_page', '' );
		$statuses     = OST_Store::statuses();

		ob_start();
		echo '<div class="ost-tasks" data-ost-tasks>';

		if ( 'yes' === $atts['show_filters'] && $tasks ) {
			$used   = array();
			$leads  = array();
			$states = array();
			$help  = false;
			foreach ( $tasks as $t ) {
				if ( ! empty( $t['category'] ) ) {
					$used[ $t['category'] ] = OST_Store::category_name( $t['category'] );
				}
				$states[ $t['status'] ] = true;
				$name = trim( $t['lead']['name'] ?? '' );
				if ( '' === $name ) {
					$help = true;
				} else {
					$leads[ $name ] = true;
				}
			}
			asort( $used, SORT_NATURAL | SORT_FLAG_CASE );
			ksort( $leads, SORT_NATURAL | SORT_FLAG_CASE );
			$uid = wp_unique_id( 'ost-' );
			echo '<div class="ost-filters">';
			printf( '<span class="ost-filter"><label for="%1$s-q">%2$s</label> <input type="search" id="%1$s-q" data-ost-search placeholder="%3$s"></span>', esc_attr( $uid ), esc_html__( 'Search', 'opensiddur-tasks' ), esc_attr__( 'Search task titles', 'opensiddur-tasks' ) );
			if ( count( $used ) > 1 ) {
				printf( '<span class="ost-filter"><label for="%1$s-c">%2$s</label> <select id="%1$s-c" data-ost-category><option value="">%3$s</option>', esc_attr( $uid ), esc_html__( 'Category', 'opensiddur-tasks' ), esc_html__( 'All', 'opensiddur-tasks' ) );
				foreach ( $used as $slug => $name ) {
					printf( '<option value="%s">%s</option>', esc_attr( $slug ), esc_html( $name ) );
				}
				echo '</select></span>';
			}
			if ( count( $leads ) + ( $help ? 1 : 0 ) > 1 ) {
				printf( '<span class="ost-filter"><label for="%1$s-l">%2$s</label> <select id="%1$s-l" data-ost-lead><option value="">%3$s</option>', esc_attr( $uid ), esc_html__( 'Lead', 'opensiddur-tasks' ), esc_html__( 'All', 'opensiddur-tasks' ) );
				if ( $help ) {
					printf( '<option value="__none">%s</option>', esc_html__( 'Help wanted (no lead yet)', 'opensiddur-tasks' ) );
				}
				foreach ( array_keys( $leads ) as $name ) {
					printf( '<option value="%s">%s</option>', esc_attr( mb_strtolower( $name ) ), esc_html( $name ) );
				}
				echo '</select></span>';
			}
			if ( count( $states ) > 1 ) {
				printf( '<span class="ost-filter"><label for="%1$s-s">%2$s</label> <select id="%1$s-s" data-ost-status><option value="">%3$s</option>', esc_attr( $uid ), esc_html__( 'Status', 'opensiddur-tasks' ), esc_html__( 'All', 'opensiddur-tasks' ) );
				foreach ( $statuses as $k => $label ) {
					if ( isset( $states[ $k ] ) ) {
						printf( '<option value="%s">%s</option>', esc_attr( $k ), esc_html( $label ) );
					}
				}
				echo '</select></span>';
			}
			echo '</div>';

			// Legend: what each category shown here means (only those with a description).
			$legend = array();
			foreach ( $used as $slug => $name ) {
				$desc = OST_Store::category_description( $slug );
				if ( '' !== $desc ) {
					$legend[ $name ] = $desc;
				}
			}
			if ( $legend ) {
				echo '<details class="ost-legend"><summary>' . esc_html__( 'What the categories mean', 'opensiddur-tasks' ) . '</summary><dl>';
				foreach ( $legend as $name => $desc ) {
					printf( '<dt>%s</dt><dd>%s</dd>', esc_html( $name ), esc_html( $desc ) );
				}
				echo '</dl></details>';
			}
		}

		if ( ! $tasks ) {
			echo '<p class="ost-empty">' . esc_html( $atts['empty'] ?: __( 'No tasks to show right now.', 'opensiddur-tasks' ) ) . '</p>';
		} else {
			echo '<table class="ost-tasks-table"><thead><tr>';
			$cols = array();
			if ( $active_view ) {
				$cols['num'] = array( '#', 'num' );
			}
			$cols['title']    = array( __( 'Task', 'opensiddur-tasks' ), 'text' );
			$cols['category'] = array( __( 'Category', 'opensiddur-tasks' ), 'text' );
			$cols['lead']     = array( __( 'Lead', 'opensiddur-tasks' ), 'text' );
			if ( ! $done_view ) {
				$cols['status'] = array( __( 'Status', 'opensiddur-tasks' ), 'text' );
			}
			$cols['submitted'] = array( __( 'Submitted', 'opensiddur-tasks' ), 'text' );
			if ( $done_view ) {
				$cols['completed'] = array( __( 'Completed', 'opensiddur-tasks' ), 'text' );
			}
			foreach ( $cols as $key => $c ) {
				printf(
					'<th scope="col" class="ost-col-%s" aria-sort="none"><button type="button" data-ost-sort="%s">%s</button></th>',
					esc_attr( $key ),
					esc_attr( $c[1] ),
					esc_html( $c[0] )
				);
			}
			echo '</tr></thead>';
			$ncols = count( $cols );

			foreach ( $tasks as $i => $t ) {
				$lead     = trim( $t['lead']['name'] ?? '' );
				$catname  = OST_Store::category_name( $t['category'] ?? '' );
				$is_act   = OST_Store::is_active( $t );
				$did      = 'ost-d-' . (int) $t['id'];
				$desc     = trim( (string) ( $t['description'] ?? '' ) );
				$has_more = '' !== $desc || ! empty( $t['related_url'] ) || ! empty( $t['requested_by'] );
				// Each task is its own <tbody>: its row plus its description row sort, filter and stripe together.
				printf(
					'<tbody class="ost-task%s" data-status="%s" data-category="%s" data-lead="%s" data-title="%s"><tr class="ost-task-row">',
					$i % 2 ? ' ost-alt' : '',
					esc_attr( $t['status'] ),
					esc_attr( $t['category'] ?? '' ),
					'' === $lead ? '__none' : esc_attr( mb_strtolower( $lead ) ),
					esc_attr( mb_strtolower( $t['title'] ) )
				);
				if ( $active_view ) {
					printf( '<td class="ost-col-num" data-sort="%d">%d</td>', $i + 1, $i + 1 );
				}

				echo '<td class="ost-col-title" data-sort="' . esc_attr( mb_strtolower( $t['title'] ) ) . '">';
				if ( $has_more ) {
					printf(
						'<button type="button" class="ost-toggle" aria-expanded="true" aria-controls="%s"><span class="ost-arrow" aria-hidden="true"></span>%s</button>',
						esc_attr( $did ),
						esc_html( $t['title'] )
					);
				} else {
					echo esc_html( $t['title'] );
				}
				echo '</td>';

				$catdesc = OST_Store::category_description( $t['category'] ?? '' );
				if ( '' !== $catdesc ) {
					printf(
						'<td class="ost-col-category" data-sort="%s"><span class="ost-cat" title="%s" tabindex="0">%s</span></td>',
						esc_attr( mb_strtolower( $catname ) ),
						esc_attr( $catdesc ),
						esc_html( $catname )
					);
				} else {
					printf( '<td class="ost-col-category" data-sort="%s">%s</td>', esc_attr( mb_strtolower( $catname ) ), esc_html( $catname ) );
				}

				echo '<td class="ost-col-lead" data-sort="' . esc_attr( '' === $lead ? '~' : mb_strtolower( $lead ) ) . '">';
				if ( '' === $lead ) {
					echo '<span class="ost-help-wanted">' . esc_html__( 'Help wanted', 'opensiddur-tasks' ) . '</span>';
				} else {
					echo esc_html( $lead );
				}
				if ( $is_act && $request_page ) {
					$url = add_query_arg( 'volunteer', (int) $t['id'], $request_page );
					printf(
						' <a class="ost-volunteer" href="%s">%s</a>',
						esc_url( $url ),
						'' === $lead ? esc_html__( 'Volunteer for this', 'opensiddur-tasks' ) : esc_html__( 'Offer to help', 'opensiddur-tasks' )
					);
				}
				echo '</td>';

				if ( ! $done_view ) {
					printf(
						'<td class="ost-col-status" data-sort="%s"><span class="ost-status ost-status-%s">%s</span></td>',
						esc_attr( (string) array_search( $t['status'], array_keys( $statuses ), true ) ),
						esc_attr( $t['status'] ),
						esc_html( $statuses[ $t['status'] ] ?? $t['status'] )
					);
				}
				printf( '<td class="ost-col-submitted" data-sort="%s">%s</td>', esc_attr( $t['date_submitted'] ?? '' ), esc_html( self::date( $t['date_submitted'] ?? '' ) ) );
				if ( $done_view ) {
					printf( '<td class="ost-col-completed" data-sort="%s">%s</td>', esc_attr( $t['date_completed'] ?? '' ), esc_html( self::date( $t['date_completed'] ?? '' ) ) );
				}
				echo '</tr>';
				if ( $has_more ) {
					printf( '<tr class="ost-desc-row" id="%s"><td colspan="%d"><div class="ost-desc">', esc_attr( $did ), (int) $ncols );
					if ( '' !== $desc ) {
						echo wp_kses_post( wpautop( make_clickable( $desc ) ) );
					}
					if ( ! empty( $t['related_url'] ) ) {
						printf( '<p><a href="%s" rel="nofollow">%s</a></p>', esc_url( $t['related_url'] ), esc_html__( 'Related link', 'opensiddur-tasks' ) );
					}
					if ( ! empty( $t['requested_by'] ) ) {
						/* translators: %s: name */
						echo '<p class="ost-credit">' . esc_html( sprintf( __( 'Requested by %s', 'opensiddur-tasks' ), $t['requested_by'] ) ) . '</p>';
					}
					echo '</div></td></tr>';
				}
				echo '</tbody>';
			}
			echo '</table>';
			echo '<p class="ost-noresults" hidden>' . esc_html__( 'No tasks match.', 'opensiddur-tasks' ) . '</p>';
		}

		if ( $request_page && $active_view ) {
			printf( '<p class="ost-request-link"><a href="%s">%s</a></p>', esc_url( $request_page ), esc_html__( 'Suggest a task or request something', 'opensiddur-tasks' ) );
		}
		echo '</div>';
		return (string) ob_get_clean();
	}

	protected static function date( string $iso ): string {
		return ( '' !== $iso && false !== strtotime( $iso ) ) ? wp_date( get_option( 'date_format' ), strtotime( $iso ) ) : '';
	}

	/* ---------------------------------------------------------------------
	 * Request form
	 * ------------------------------------------------------------------ */

	public static function shortcode_form(): string {
		self::enqueue();
		$turnstile = defined( 'OPENSIDDUR_TURNSTILE_SITE_KEY' ) && defined( 'OPENSIDDUR_TURNSTILE_SECRET_KEY' );
		if ( $turnstile ) {
			wp_enqueue_script( 'cf-turnstile' );
		}

		$state = sanitize_key( $_GET['ost_request'] ?? '' );
		if ( 'sent' === $state ) {
			return '<div class="ost-form-message ost-ok" role="status"><p>' . esc_html__( 'Thank you! Your message was received and will be reviewed by the project. Approved requests appear on the current tasks list.', 'opensiddur-tasks' ) . '</p></div>';
		}

		// Restore what the visitor typed after a failed check.
		$draft = array();
		$token = sanitize_key( $_GET['ost_draft'] ?? '' );
		if ( $token ) {
			$draft = get_transient( 'ost_draft_' . $token ) ?: array();
		}

		// Volunteer mode: ?volunteer=<task id>.
		$task_id = (int) ( $_GET['volunteer'] ?? ( $draft['task_id'] ?? 0 ) );
		$task    = $task_id ? OST_Store::find_task( $task_id ) : null;
		if ( $task && ( empty( $task['visible'] ) || ! OST_Store::is_active( $task ) ) ) {
			$task = null;
		}

		$errors = array(
			'js'        => __( 'Please enable JavaScript to send this form.', 'opensiddur-tasks' ),
			'fast'      => __( 'That was very quick. Please check your entry and send it again.', 'opensiddur-tasks' ),
			'rate'      => __( 'You have sent several messages in the last hour. Please try again later.', 'opensiddur-tasks' ),
			'captcha'   => __( 'The anti-spam check failed. Please try again.', 'opensiddur-tasks' ),
			'required'  => __( 'Please fill in the required fields.', 'opensiddur-tasks' ),
			'contact'   => __( 'Please tell us how to reach you, so we can follow up on your offer.', 'opensiddur-tasks' ),
			'links'     => __( 'Your message contains too many links.', 'opensiddur-tasks' ),
			'full'      => __( 'The request queue is full right now. Please try again in a few days.', 'opensiddur-tasks' ),
			'save'      => __( 'Sorry, your message could not be saved. Please try again later.', 'opensiddur-tasks' ),
		);
		$err = sanitize_key( $_GET['ost_code'] ?? '' );

		$d = fn( $k, $default = '' ) => $draft[ $k ] ?? $default;

		ob_start();
		echo '<div class="ost-form-wrap" id="ost-form">';
		if ( 'error' === $state && isset( $errors[ $err ] ) ) {
			echo '<div class="ost-form-message ost-error" role="alert"><p>' . esc_html( $errors[ $err ] ) . '</p></div>';
		}
		?>
		<form class="ost-request-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-ost-form>
			<input type="hidden" name="action" value="ost_submit_request">
			<input type="hidden" name="return_to" value="<?php echo esc_url( remove_query_arg( array( 'ost_request', 'ost_code', 'ost_draft' ) ) ); ?>">
			<input type="hidden" name="ost_js" value="">
			<input type="hidden" name="ost_t0" value="">
			<input type="hidden" name="ost_t1" value="">
			<div class="ost-hp" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

			<?php if ( $task ) : ?>
				<input type="hidden" name="task_id" value="<?php echo (int) $task['id']; ?>">
				<p class="ost-volunteer-intro">
					<?php
					/* translators: %s: task title */
					echo esc_html( sprintf( __( 'You are offering to help with: “%s”', 'opensiddur-tasks' ), $task['title'] ) );
					?>
				</p>
				<p>
					<label for="ost-f-desc"><?php esc_html_e( 'Tell us a little about yourself and how you would like to help', 'opensiddur-tasks' ); ?> <span class="ost-req"><?php esc_html_e( '(required)', 'opensiddur-tasks' ); ?></span></label>
					<textarea id="ost-f-desc" name="description" rows="6" maxlength="5000" required><?php echo esc_textarea( $d( 'description' ) ); ?></textarea>
				</p>
			<?php else : ?>
				<p>
					<label for="ost-f-title"><?php esc_html_e( 'What are you requesting?', 'opensiddur-tasks' ); ?> <span class="ost-req"><?php esc_html_e( '(required)', 'opensiddur-tasks' ); ?></span></label>
					<input type="text" id="ost-f-title" name="title" maxlength="200" required value="<?php echo esc_attr( $d( 'title' ) ); ?>">
					<span class="ost-hint"><?php esc_html_e( 'A short title, e.g. “Transcribe the 1928 edition of …” or “Fix a typo in …”.', 'opensiddur-tasks' ); ?></span>
				</p>
				<p>
					<label for="ost-f-cat"><?php esc_html_e( 'Kind of request', 'opensiddur-tasks' ); ?></label>
					<select id="ost-f-cat" name="category">
						<option value=""><?php esc_html_e( 'Not sure', 'opensiddur-tasks' ); ?></option>
						<?php foreach ( OST_Store::categories() as $c ) : ?>
							<option value="<?php echo esc_attr( $c['slug'] ); ?>" <?php selected( $d( 'category' ), $c['slug'] ); ?>><?php echo esc_html( $c['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label for="ost-f-desc"><?php esc_html_e( 'Details', 'opensiddur-tasks' ); ?> <span class="ost-req"><?php esc_html_e( '(required)', 'opensiddur-tasks' ); ?></span></label>
					<textarea id="ost-f-desc" name="description" rows="6" maxlength="5000" required><?php echo esc_textarea( $d( 'description' ) ); ?></textarea>
				</p>
				<p>
					<label for="ost-f-url"><?php esc_html_e( 'Related link', 'opensiddur-tasks' ); ?> <span class="ost-req"><?php esc_html_e( '(optional)', 'opensiddur-tasks' ); ?></span></label>
					<input type="url" id="ost-f-url" name="related_url" maxlength="500" value="<?php echo esc_attr( $d( 'related_url' ) ); ?>" placeholder="https://">
				</p>
			<?php endif; ?>

			<fieldset class="ost-private">
				<legend><?php esc_html_e( 'About you', 'opensiddur-tasks' ); ?></legend>
				<p class="ost-hint"><?php esc_html_e( 'Your contact details are seen only by project administrators and are never published.', 'opensiddur-tasks' ); ?></p>
				<p>
					<label for="ost-f-name"><?php esc_html_e( 'Your name', 'opensiddur-tasks' ); ?><?php echo ' <span class="ost-req">' . ( $task ? esc_html__( '(required)', 'opensiddur-tasks' ) : esc_html__( '(optional)', 'opensiddur-tasks' ) ) . '</span>'; ?></label>
					<input type="text" id="ost-f-name" name="name" maxlength="100" value="<?php echo esc_attr( $d( 'name' ) ); ?>" <?php echo $task ? 'required' : ''; ?>>
				</p>
				<p>
					<label for="ost-f-contact"><?php esc_html_e( 'Email or other way to reach you', 'opensiddur-tasks' ); ?><?php echo $task ? ' <span class="ost-req">' . esc_html__( '(required)', 'opensiddur-tasks' ) . '</span>' : ' <span class="ost-req">' . esc_html__( '(optional)', 'opensiddur-tasks' ) . '</span>'; ?></label>
					<input type="text" id="ost-f-contact" name="contact" maxlength="200" value="<?php echo esc_attr( $d( 'contact' ) ); ?>" <?php echo $task ? 'required' : ''; ?>>
				</p>
				<?php if ( ! $task ) : ?>
				<p class="ost-check">
					<label><input type="checkbox" name="credit_ok" value="1" <?php checked( ! empty( $draft['credit_ok'] ) ); ?>> <?php esc_html_e( 'You may credit me by name on the public task list', 'opensiddur-tasks' ); ?></label>
				</p>
				<?php endif; ?>
			</fieldset>

			<?php if ( $turnstile ) : ?>
				<div class="cf-turnstile" data-sitekey="<?php echo esc_attr( OPENSIDDUR_TURNSTILE_SITE_KEY ); ?>"></div>
			<?php endif; ?>

			<p class="ost-submit"><button type="submit" class="os-btn"><?php echo $task ? esc_html__( 'Send my offer', 'opensiddur-tasks' ) : esc_html__( 'Send request', 'opensiddur-tasks' ); ?></button></p>
			<noscript><p class="ost-error"><?php echo esc_html( $errors['js'] ); ?></p></noscript>
		</form>
		<?php
		echo '</div>';
		return (string) ob_get_clean();
	}

	protected static function client_ip(): string {
		$ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
		return (string) filter_var( wp_unslash( $ip ), FILTER_VALIDATE_IP );
	}

	/** Sends the visitor back to the form, keeping what they typed for 15 minutes. */
	protected static function back( string $return_to, string $code, array $draft = array() ): void {
		$args = array( 'ost_request' => 'error', 'ost_code' => $code );
		if ( $draft ) {
			$token = strtolower( wp_generate_password( 20, false ) );
			set_transient( 'ost_draft_' . $token, $draft, 15 * MINUTE_IN_SECONDS );
			$args['ost_draft'] = $token;
		}
		wp_safe_redirect( add_query_arg( $args, $return_to ) . '#ost-form' );
		exit;
	}

	public static function handle_submit(): void {
		$return_to = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['return_to'] ?? '' ) ), home_url( '/' ) );

		$draft = array(
			'title'       => sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ),
			'description' => sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ),
			'category'    => sanitize_title( wp_unslash( $_POST['category'] ?? '' ) ),
			'related_url' => esc_url_raw( wp_unslash( $_POST['related_url'] ?? '' ) ),
			'name'        => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'contact'     => sanitize_text_field( wp_unslash( $_POST['contact'] ?? '' ) ),
			'credit_ok'   => ! empty( $_POST['credit_ok'] ),
			'task_id'     => (int) ( $_POST['task_id'] ?? 0 ),
		);
		$draft['title']       = mb_substr( $draft['title'], 0, 200 );
		$draft['description'] = mb_substr( $draft['description'], 0, 5000 );
		$draft['name']        = mb_substr( $draft['name'], 0, 100 );
		$draft['contact']     = mb_substr( $draft['contact'], 0, 200 );

		// 1. Honeypot: pretend it worked.
		if ( ! empty( $_POST['website'] ) ) {
			wp_safe_redirect( add_query_arg( 'ost_request', 'sent', $return_to ) );
			exit;
		}
		// 2. JavaScript ran and the form was open for a few seconds (set by frontend.js).
		if ( 'ok' !== ( $_POST['ost_js'] ?? '' ) ) {
			self::back( $return_to, 'js', $draft );
		}
		$elapsed = ( (int) ( $_POST['ost_t1'] ?? 0 ) - (int) ( $_POST['ost_t0'] ?? 0 ) ) / 1000;
		if ( $elapsed < self::MIN_SECONDS ) {
			self::back( $return_to, 'fast', $draft );
		}
		// 3. Rate limit per visitor.
		$rl_key = 'ost_rl_' . md5( self::client_ip() . wp_salt( 'nonce' ) );
		$count  = (int) get_transient( $rl_key );
		if ( $count >= self::RATE_LIMIT ) {
			self::back( $return_to, 'rate', $draft );
		}
		// 4. Cloudflare Turnstile, if configured.
		if ( defined( 'OPENSIDDUR_TURNSTILE_SITE_KEY' ) && defined( 'OPENSIDDUR_TURNSTILE_SECRET_KEY' ) ) {
			$resp = wp_remote_post(
				'https://challenges.cloudflare.com/turnstile/v0/siteverify',
				array(
					'timeout' => 10,
					'body'    => array(
						'secret'   => OPENSIDDUR_TURNSTILE_SECRET_KEY,
						'response' => sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ?? '' ) ),
						'remoteip' => self::client_ip(),
					),
				)
			);
			$body = is_wp_error( $resp ) ? null : json_decode( wp_remote_retrieve_body( $resp ), true );
			if ( empty( $body['success'] ) ) {
				self::back( $return_to, 'captcha', $draft );
			}
		}
		// 5. Content checks.
		$volunteer = $draft['task_id'] > 0;
		if ( $volunteer ) {
			$task = OST_Store::find_task( $draft['task_id'] );
			if ( ! $task ) {
				$volunteer         = false;
				$draft['task_id']  = 0;
			} else {
				/* translators: %s: task title */
				$draft['title'] = sprintf( __( 'Volunteer: %s', 'opensiddur-tasks' ), $task['title'] );
			}
		}
		if ( '' === $draft['title'] || '' === $draft['description'] ) {
			self::back( $return_to, 'required', $draft );
		}
		if ( $volunteer && ( '' === $draft['contact'] || '' === $draft['name'] ) ) {
			self::back( $return_to, 'contact', $draft );
		}
		if ( preg_match_all( '#https?://#i', $draft['title'] . ' ' . $draft['description'] ) > 5 ) {
			self::back( $return_to, 'links', $draft );
		}

		// 6. Save.
		$result = OST_Store::update(
			OST_Store::REQUESTS,
			function ( &$data ) use ( $draft, $volunteer ) {
				$pending = count( array_filter( $data['requests'], fn( $r ) => 'new' === ( $r['status'] ?? '' ) ) );
				if ( $pending >= self::MAX_PENDING ) {
					return 'full';
				}
				$data['requests'][] = array(
					'id'          => (int) $data['next_id'],
					'type'        => $volunteer ? 'volunteer' : 'request',
					'task_id'     => $volunteer ? $draft['task_id'] : null,
					'title'       => $draft['title'],
					'description' => $draft['description'],
					'category'    => $volunteer ? '' : $draft['category'],
					'related_url' => $volunteer ? '' : $draft['related_url'],
					'name'        => $draft['name'],
					'contact'     => $draft['contact'],
					'credit_ok'   => $draft['credit_ok'],
					'submitted'   => gmdate( 'c' ),
					'status'      => 'new',
				);
				$data['next_id'] = (int) $data['next_id'] + 1;
				return 'ok';
			}
		);
		if ( 'full' === $result ) {
			self::back( $return_to, 'full', $draft );
		}
		if ( 'ok' !== $result ) {
			self::back( $return_to, 'save', $draft );
		}
		set_transient( $rl_key, $count + 1, HOUR_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'ost_request', 'sent', remove_query_arg( 'volunteer', $return_to ) ) );
		exit;
	}
}
