<?php
/**
 * Admin screens: task list, add/edit task, request review, settings.
 */

defined( 'ABSPATH' ) || exit;

class OST_Admin {

	const CAP = 'manage_options';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_post_ost_save_task', array( __CLASS__, 'save_task' ) );
		add_action( 'admin_post_ost_task_action', array( __CLASS__, 'task_action' ) );
		add_action( 'admin_post_ost_request_action', array( __CLASS__, 'request_action' ) );
		add_action( 'admin_post_ost_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_ost_quick_edit', array( __CLASS__, 'quick_edit' ) );
		add_action( 'admin_post_ost_save_github', array( __CLASS__, 'save_github' ) );
		add_action( 'admin_post_ost_github_sync', array( __CLASS__, 'github_sync_now' ) );
		add_filter( 'set_screen_option_ost_tasks_per_page', fn( $keep, $option, $value ) => max( 1, min( 999, (int) $value ) ), 10, 3 );
	}

	public static function menu(): void {
		$new   = OST_Store::new_request_count();
		$badge = $new ? ' <span class="awaiting-mod count-' . $new . '"><span class="pending-count">' . $new . '</span></span>' : '';

		$hook = add_menu_page( __( 'Project Tasks', 'opensiddur-tasks' ), __( 'Project Tasks', 'opensiddur-tasks' ) . $badge, self::CAP, 'ost-tasks', array( __CLASS__, 'page_tasks' ), 'dashicons-list-view', 26 );
		add_submenu_page( 'ost-tasks', __( 'All tasks', 'opensiddur-tasks' ), __( 'All tasks', 'opensiddur-tasks' ), self::CAP, 'ost-tasks', array( __CLASS__, 'page_tasks' ) );
		add_submenu_page( 'ost-tasks', __( 'Add task', 'opensiddur-tasks' ), __( 'Add task', 'opensiddur-tasks' ), self::CAP, 'ost-task-edit', array( __CLASS__, 'page_edit' ) );
		$rhook = add_submenu_page( 'ost-tasks', __( 'Requests', 'opensiddur-tasks' ), __( 'Requests', 'opensiddur-tasks' ) . $badge, self::CAP, 'ost-requests', array( __CLASS__, 'page_requests' ) );
		add_submenu_page( 'ost-tasks', __( 'Task settings', 'opensiddur-tasks' ), __( 'Settings', 'opensiddur-tasks' ), self::CAP, 'ost-settings', array( __CLASS__, 'page_settings' ) );

		add_action( 'load-' . $hook, array( __CLASS__, 'bulk_tasks' ) );
		add_action(
			'load-' . $hook,
			fn() => add_screen_option(
				'per_page',
				array(
					'label'   => __( 'Tasks per page', 'opensiddur-tasks' ),
					'default' => 50,
					'option'  => 'ost_tasks_per_page',
				)
			)
		);
		add_action( 'load-' . $rhook, array( __CLASS__, 'bulk_requests' ) );
	}

	public static function assets( string $hook ): void {
		if ( str_contains( $hook, 'ost-' ) ) {
			wp_enqueue_style( 'ost-admin', OST_URL . 'assets/admin.css', array(), OST_VERSION );
			wp_enqueue_script( 'ost-admin', OST_URL . 'assets/admin.js', array(), OST_VERSION, true );
		}
	}

	public static function format_date( string $iso ): string {
		if ( '' === $iso || false === strtotime( $iso ) ) {
			return '—';
		}
		return esc_html( wp_date( 'Y-m-d', strtotime( $iso ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Lead field: one text box with type-ahead. Picking "Name (123)" links
	 * the lead to site user 123; any other text is kept as a plain name.
	 * ------------------------------------------------------------------ */

	protected static bool $datalist_printed = false;

	public static function lead_value( array $lead ): string {
		$name = trim( $lead['name'] ?? '' );
		$uid  = (int) ( $lead['user_id'] ?? 0 );
		return $uid ? sprintf( '%s (%d)', $name, $uid ) : $name;
	}

	/** Prints the shared list of site users once per page. */
	public static function users_datalist(): void {
		if ( self::$datalist_printed ) {
			return;
		}
		self::$datalist_printed = true;
		$users = get_users( array( 'fields' => array( 'ID', 'display_name' ), 'orderby' => 'display_name' ) );
		echo '<datalist id="ost-users">';
		foreach ( $users as $u ) {
			printf( '<option value="%s">', esc_attr( sprintf( '%s (%d)', $u->display_name, $u->ID ) ) );
		}
		echo '</datalist>';
	}

	/** Lead input. $form ties it to a form elsewhere on the page (quick edit). */
	public static function lead_input( string $name, string $value, string $id = '', string $form = '' ): string {
		return sprintf(
			'<input type="text" name="%s" value="%s" list="ost-users" class="regular-text ost-lead-input" autocomplete="off" placeholder="%s"%s%s>',
			esc_attr( $name ),
			esc_attr( $value ),
			esc_attr__( 'Type a name; empty means help wanted', 'opensiddur-tasks' ),
			$id ? ' id="' . esc_attr( $id ) . '"' : '',
			$form ? ' form="' . esc_attr( $form ) . '"' : ''
		);
	}

	/** Turns the lead box's text into the stored lead. */
	public static function parse_lead( string $raw ): array {
		$raw = trim( sanitize_text_field( $raw ) );
		if ( preg_match( '/^(.*)\((\d+)\)\s*$/u', $raw, $m ) ) {
			$user = get_userdata( (int) $m[2] );
			if ( $user ) {
				return array( 'name' => $user->display_name, 'user_id' => (int) $user->ID );
			}
			$raw = trim( $m[1] );
		}
		return array( 'name' => $raw, 'user_id' => 0 );
	}

	protected static function redirect( string $page, array $args = array() ): void {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	protected static function check( string $nonce_action ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'opensiddur-tasks' ), 403 );
		}
		check_admin_referer( $nonce_action );
	}

	/** Shows the result of the last action, or a storage problem. */
	public static function notices(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! str_contains( $screen->id, 'ost-' ) ) {
			return;
		}
		if ( ! OST_Store::ensure_dir() ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( sprintf( __( 'The task data folder %s is missing or not writable. Nothing can be saved until this is fixed.', 'opensiddur-tasks' ), OST_Store::dir() ) ) );
		}
		$messages = array(
			'saved'    => __( 'Task saved.', 'opensiddur-tasks' ),
			'created'  => __( 'Task added.', 'opensiddur-tasks' ),
			'approved' => __( 'Request approved and added to the task list.', 'opensiddur-tasks' ),
			'deleted'  => __( 'Deleted.', 'opensiddur-tasks' ),
			'updated'  => __( 'Updated.', 'opensiddur-tasks' ),
			'lead'     => __( 'Volunteer set as lead.', 'opensiddur-tasks' ),
			'settings' => __( 'Settings saved.', 'opensiddur-tasks' ),
			'synced'   => __( 'GitHub sync finished. The results are under “Last sync” below.', 'opensiddur-tasks' ),
		);
		$msg = sanitize_key( $_GET['ost_msg'] ?? '' );
		if ( isset( $messages[ $msg ] ) ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $messages[ $msg ] ) );
		}
		$err = sanitize_text_field( wp_unslash( $_GET['ost_err'] ?? '' ) );
		if ( $err ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $err ) );
		}
	}

	protected static function fail( $result, string $page, array $args = array() ): void {
		if ( is_wp_error( $result ) ) {
			self::redirect( $page, array_merge( $args, array( 'ost_err' => rawurlencode( $result->get_error_message() ) ) ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Task list
	 * ------------------------------------------------------------------ */

	public static function page_tasks(): void {
		$table = new OST_Tasks_Table();
		$table->prepare_items();
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Project Tasks', 'opensiddur-tasks' ) . '</h1>';
		printf( ' <a href="%s" class="page-title-action">%s</a>', esc_url( admin_url( 'admin.php?page=ost-task-edit' ) ), esc_html__( 'Add task', 'opensiddur-tasks' ) );
		echo '<hr class="wp-header-end">';
		$table->views();
		echo '<form method="get"><input type="hidden" name="page" value="ost-tasks">';
		printf( '<input type="hidden" name="view" value="%s">', esc_attr( sanitize_key( $_GET['view'] ?? 'active' ) ) );
		$table->search_box( __( 'Search titles', 'opensiddur-tasks' ), 'ost-task' );
		$table->display();
		echo '</form>';
		self::users_datalist();
		$table->print_quick_forms();
		echo '<p class="description">' . esc_html__( 'Priority arrows move a task among active tasks (queued and in progress), or among finished and declined tasks if it is one of those.', 'opensiddur-tasks' ) . '</p>';
		echo '</div>';
	}

	/** Bulk actions submitted from the task list (GET form). */
	public static function bulk_tasks(): void {
		$table  = new OST_Tasks_Table();
		$action = $table->current_action();
		if ( ! $action || ( empty( $_GET['ids'] ) && empty( $_GET['bulk_all'] ) ) ) {
			return;
		}
		self::check( 'bulk-tasks' );
		$ids = array_map( 'intval', (array) ( $_GET['ids'] ?? array() ) );
		if ( ! empty( $_GET['bulk_all'] ) ) {
			$ids = array_map( fn( $t ) => (int) $t['id'], OST_Tasks_Table::filtered_tasks() );
		}
		$bulk_lead = self::parse_lead( wp_unslash( $_GET['bulk_lead'] ?? '' ) );
		$bulk_cat  = sanitize_title( wp_unslash( $_GET['bulk_category'] ?? '' ) );
		$doomed    = 'delete' === $action ? self::tasks_by_id( $ids ) : array();
		$result    = OST_Store::update(
			OST_Store::TASKS,
			function ( &$data ) use ( $action, $ids, $bulk_lead, $bulk_cat ) {
				if ( 'delete' === $action ) {
					$data['tasks'] = array_values( array_filter( $data['tasks'], fn( $t ) => ! in_array( (int) $t['id'], $ids, true ) ) );
					return true;
				}
				foreach ( $data['tasks'] as &$t ) {
					if ( ! in_array( (int) $t['id'], $ids, true ) ) {
						continue;
					}
					if ( 'show' === $action || 'hide' === $action ) {
						$t['visible'] = 'show' === $action;
					} elseif ( str_starts_with( $action, 'status_' ) ) {
						self::apply_status( $t, substr( $action, 7 ) );
					} elseif ( 'set_lead' === $action ) {
						$t['lead'] = $bulk_lead;
					} elseif ( 'set_category' === $action ) {
						$t['category'] = $bulk_cat;
					}
					$t['date_updated'] = gmdate( 'c' );
				}
				return true;
			}
		);
		self::fail( $result, 'ost-tasks' );
		OST_GitHub::ignore_tasks( $doomed );
		$keep = array_intersect_key( wp_unslash( $_GET ), array_flip( array( 'view', 's', 'lead', 'category', 'orderby', 'order', 'paged' ) ) );
		self::redirect( 'ost-tasks', array_merge( array_map( 'rawurlencode', array_map( 'strval', $keep ) ), array( 'ost_msg' => 'delete' === $action ? 'deleted' : 'updated' ) ) );
	}

	/** The tasks with these ids (read before a delete, to remember their GitHub issues). */
	protected static function tasks_by_id( array $ids ): array {
		return array_values( array_filter( OST_Store::read( OST_Store::TASKS )['tasks'], fn( $t ) => in_array( (int) $t['id'], $ids, true ) ) );
	}

	protected static function apply_status( array &$task, string $status ): void {
		if ( ! isset( OST_Store::statuses()[ $status ] ) ) {
			return;
		}
		$task['status'] = $status;
		if ( 'done' === $status ) {
			$task['date_completed'] = ( $task['date_completed'] ?? null ) ?: gmdate( 'c' );
		} else {
			$task['date_completed'] = null;
		}
	}

	/** Single-row actions: move, show/hide, delete. */
	public static function task_action(): void {
		$id = (int) ( $_GET['id'] ?? 0 );
		self::check( 'ost_task_action_' . $id );
		$do     = sanitize_key( $_GET['do'] ?? '' );
		$doomed = 'delete' === $do ? self::tasks_by_id( array( $id ) ) : array();
		$result = OST_Store::update(
			OST_Store::TASKS,
			function ( &$data ) use ( $id, $do ) {
				if ( in_array( $do, array( 'up', 'down', 'top', 'bottom' ), true ) ) {
					$data['tasks'] = OST_Store::move( $data['tasks'], $id, $do );
				} elseif ( 'delete' === $do ) {
					$data['tasks'] = array_values( array_filter( $data['tasks'], fn( $t ) => (int) $t['id'] !== $id ) );
				} elseif ( 'toggle' === $do ) {
					foreach ( $data['tasks'] as &$t ) {
						if ( (int) $t['id'] === $id ) {
							$t['visible']      = empty( $t['visible'] );
							$t['date_updated'] = gmdate( 'c' );
						}
					}
				} else {
					return false;
				}
				return true;
			}
		);
		self::fail( $result, 'ost-tasks' );
		OST_GitHub::ignore_tasks( $doomed );
		// Return to the same filtered/sorted list view.
		$back = wp_get_referer();
		if ( $back && str_contains( $back, 'page=ost-tasks' ) ) {
			wp_safe_redirect( remove_query_arg( array( 'ost_msg', 'ost_err' ), $back ) );
			exit;
		}
		self::redirect( 'ost-tasks', array( 'ost_msg' => 'delete' === $do ? 'deleted' : 'updated' ) );
	}

	/** Saves a task's quick-edit row. */
	public static function quick_edit(): void {
		$id = (int) ( $_POST['id'] ?? 0 );
		self::check( 'ost_quick_edit_' . $id );
		$title  = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		$lead   = self::parse_lead( wp_unslash( $_POST['lead'] ?? '' ) );
		$status = sanitize_key( $_POST['status'] ?? '' );
		$cat    = sanitize_title( wp_unslash( $_POST['category'] ?? '' ) );
		$vis    = ! empty( $_POST['visible'] );
		$result = OST_Store::update(
			OST_Store::TASKS,
			function ( &$data ) use ( $id, $title, $lead, $status, $cat, $vis ) {
				foreach ( $data['tasks'] as &$t ) {
					if ( (int) $t['id'] === $id ) {
						if ( '' !== $title ) {
							$t['title'] = $title;
						}
						$t['lead']     = $lead;
						$t['category'] = $cat;
						$t['visible']  = $vis;
						self::apply_status( $t, $status );
						$t['date_updated'] = gmdate( 'c' );
						return true;
					}
				}
				return false;
			}
		);
		self::fail( $result, 'ost-tasks' );
		$back = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['return_to'] ?? '' ) ), admin_url( 'admin.php?page=ost-tasks' ) );
		wp_safe_redirect( add_query_arg( 'ost_msg', 'saved', remove_query_arg( array( 'ost_msg', 'ost_err' ), $back ) ) . '#task-' . $id );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Add / edit task, review request
	 * ------------------------------------------------------------------ */

	public static function page_edit(): void {
		$task    = null;
		$request = null;
		if ( ! empty( $_GET['id'] ) ) {
			$task = OST_Store::find_task( (int) $_GET['id'] );
			if ( ! $task ) {
				echo '<div class="wrap"><p>' . esc_html__( 'That task no longer exists.', 'opensiddur-tasks' ) . '</p></div>';
				return;
			}
		} elseif ( ! empty( $_GET['request'] ) ) {
			$request = OST_Store::find_request( (int) $_GET['request'] );
			if ( ! $request ) {
				echo '<div class="wrap"><p>' . esc_html__( 'That request no longer exists.', 'opensiddur-tasks' ) . '</p></div>';
				return;
			}
		}

		echo '<div class="wrap ost-edit">';
		if ( $task ) {
			/* translators: %d: task number */
			echo '<h1>' . esc_html( sprintf( __( 'Edit task #%d', 'opensiddur-tasks' ), (int) $task['id'] ) ) . '</h1>';
		} elseif ( $request ) {
			echo '<h1>' . esc_html__( 'Review request', 'opensiddur-tasks' ) . '</h1>';
			self::request_box( $request );
			if ( 'volunteer' === ( $request['type'] ?? '' ) ) {
				self::volunteer_actions( $request );
				echo '</div>';
				return;
			}
		} else {
			echo '<h1>' . esc_html__( 'Add task', 'opensiddur-tasks' ) . '</h1>';
		}

		// Values for the form: the task, else the request, else blanks.
		$v = $task ?? array(
			'id'             => 0,
			'title'          => $request['title'] ?? '',
			'description'    => $request['description'] ?? '',
			'category'       => $request['category'] ?? '',
			'status'         => 'queued',
			'visible'        => true,
			'lead'           => array( 'name' => '', 'user_id' => 0 ),
			'requested_by'   => ( $request && ! empty( $request['credit_ok'] ) ) ? $request['name'] : '',
			'related_url'    => $request['related_url'] ?? '',
			'date_submitted' => $request['submitted'] ?? gmdate( 'c' ),
		);
		self::users_datalist();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ost_save_task">
			<input type="hidden" name="id" value="<?php echo (int) $v['id']; ?>">
			<input type="hidden" name="request_id" value="<?php echo (int) ( $request['id'] ?? 0 ); ?>">
			<input type="hidden" name="date_submitted_orig" value="<?php echo esc_attr( $v['date_submitted'] ?? '' ); ?>">
			<?php wp_nonce_field( 'ost_save_task' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ost-title"><?php esc_html_e( 'Title', 'opensiddur-tasks' ); ?></label></th>
					<td><input type="text" id="ost-title" name="title" class="large-text" maxlength="200" required value="<?php echo esc_attr( $v['title'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="ost-desc"><?php esc_html_e( 'Description', 'opensiddur-tasks' ); ?></label></th>
					<td><textarea id="ost-desc" name="description" class="large-text" rows="8"><?php echo esc_textarea( $v['description'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Shown publicly when the task is visible. Basic HTML (links, emphasis) is allowed.', 'opensiddur-tasks' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="ost-cat"><?php esc_html_e( 'Category', 'opensiddur-tasks' ); ?></label></th>
					<td><select id="ost-cat" name="category">
						<option value=""><?php esc_html_e( '— None —', 'opensiddur-tasks' ); ?></option>
						<?php foreach ( OST_Store::categories() as $c ) : ?>
							<option value="<?php echo esc_attr( $c['slug'] ); ?>" <?php selected( $v['category'], $c['slug'] ); ?>><?php echo esc_html( $c['name'] ); ?></option>
						<?php endforeach; ?>
					</select></td>
				</tr>
				<tr>
					<th scope="row"><label for="ost-status"><?php esc_html_e( 'Status', 'opensiddur-tasks' ); ?></label></th>
					<td><select id="ost-status" name="status">
						<?php foreach ( OST_Store::statuses() as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $v['status'], $k ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Visibility', 'opensiddur-tasks' ); ?></th>
					<td><label><input type="checkbox" name="visible" value="1" <?php checked( ! empty( $v['visible'] ) ); ?>> <?php esc_html_e( 'Show on the public task lists', 'opensiddur-tasks' ); ?></label>
					<p class="description"><?php esc_html_e( 'Hide declined requests and ones that are not yet actionable. Hidden tasks still appear in tasks.json, which is public on GitHub.', 'opensiddur-tasks' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="ost-lead"><?php esc_html_e( 'Lead', 'opensiddur-tasks' ); ?></label></th>
					<td>
						<?php echo self::lead_input( 'lead', self::lead_value( $v['lead'] ?? array() ), 'ost-lead' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
						<p class="description"><?php esc_html_e( 'Start typing to pick a site user, shown as “Name (ID)”, or type any name. Leave empty to show the task as “Help wanted”.', 'opensiddur-tasks' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ost-reqby"><?php esc_html_e( 'Requested by', 'opensiddur-tasks' ); ?></label></th>
					<td><input type="text" id="ost-reqby" name="requested_by" class="regular-text" value="<?php echo esc_attr( $v['requested_by'] ?? '' ); ?>">
					<p class="description"><?php esc_html_e( 'Public credit. Filled in only if the requester agreed to be credited.', 'opensiddur-tasks' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="ost-url"><?php esc_html_e( 'Related link', 'opensiddur-tasks' ); ?></label></th>
					<td><input type="url" id="ost-url" name="related_url" class="large-text" value="<?php echo esc_attr( $v['related_url'] ?? '' ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="ost-gh"><?php esc_html_e( 'GitHub issue', 'opensiddur-tasks' ); ?></label></th>
					<td><input type="url" id="ost-gh" name="github_url" class="large-text" placeholder="https://github.com/opensiddur/opensiddur-processor/issues/123" value="<?php echo esc_attr( $v['github']['url'] ?? '' ); ?>">
					<p class="description"><?php esc_html_e( 'Optional. When the issue is closed on GitHub, the nightly sync marks this task Done (or Declined, if closed as “not planned”); when it is reopened, the task goes back to In progress. Linking a task also stops the sync from adding a second task for the same issue.', 'opensiddur-tasks' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="ost-date"><?php esc_html_e( 'Date submitted', 'opensiddur-tasks' ); ?></label></th>
					<td><input type="date" id="ost-date" name="date_submitted" value="<?php echo esc_attr( substr( (string) ( $v['date_submitted'] ?? '' ), 0, 10 ) ); ?>"></td>
				</tr>
				<?php if ( ! $task ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Place in queue', 'opensiddur-tasks' ); ?></th>
					<td>
						<label><input type="radio" name="position" value="bottom" checked> <?php esc_html_e( 'Bottom', 'opensiddur-tasks' ); ?></label>&nbsp;&nbsp;
						<label><input type="radio" name="position" value="top"> <?php esc_html_e( 'Top', 'opensiddur-tasks' ); ?></label>
					</td>
				</tr>
				<?php endif; ?>
			</table>
			<?php
			if ( $request ) {
				submit_button( __( 'Approve and add to tasks', 'opensiddur-tasks' ) );
			} else {
				submit_button( $task ? __( 'Save task', 'opensiddur-tasks' ) : __( 'Add task', 'opensiddur-tasks' ) );
			}
			?>
		</form>
		<?php
		if ( $request ) {
			self::request_buttons( $request, array( 'handled', 'spam', 'delete' ) );
		}
		echo '</div>';
	}

	/** The private details of a request, shown only to admins. */
	protected static function request_box( array $r ): void {
		$statuses = OST_Requests_Table::request_statuses();
		echo '<div class="ost-request-box"><h2>' . esc_html__( 'Submitted by visitor (private)', 'opensiddur-tasks' ) . '</h2><dl>';
		$rows = array(
			__( 'Submitted', 'opensiddur-tasks' )        => self::format_date( $r['submitted'] ?? '' ),
			__( 'Status', 'opensiddur-tasks' )           => esc_html( $statuses[ $r['status'] ] ?? $r['status'] ),
			__( 'Name', 'opensiddur-tasks' )             => esc_html( $r['name'] ?: '—' ),
			__( 'Contact', 'opensiddur-tasks' )          => esc_html( $r['contact'] ?: '—' ),
			__( 'May credit publicly', 'opensiddur-tasks' ) => ! empty( $r['credit_ok'] ) ? esc_html__( 'Yes', 'opensiddur-tasks' ) : esc_html__( 'No', 'opensiddur-tasks' ),
			__( 'Title', 'opensiddur-tasks' )            => esc_html( $r['title'] ),
			__( 'Message', 'opensiddur-tasks' )          => nl2br( esc_html( $r['description'] ?? '' ) ),
		);
		if ( ! empty( $r['related_url'] ) ) {
			$rows[ __( 'Related link', 'opensiddur-tasks' ) ] = sprintf( '<a href="%1$s" rel="nofollow noopener" target="_blank">%1$s</a>', esc_url( $r['related_url'] ) );
		}
		foreach ( $rows as $label => $html ) {
			echo '<dt>' . esc_html( $label ) . '</dt><dd>' . $html . '</dd>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
		}
		echo '</dl></div>';
	}

	protected static function request_buttons( array $r, array $which ): void {
		$labels = array(
			'assign_lead' => __( 'Set as lead on that task', 'opensiddur-tasks' ),
			'handled'     => __( 'Mark handled without adding a task', 'opensiddur-tasks' ),
			'spam'        => __( 'Delete as spam', 'opensiddur-tasks' ),
			'delete'      => __( 'Delete', 'opensiddur-tasks' ),
		);
		echo '<p class="ost-request-actions">';
		foreach ( $which as $do ) {
			$url = wp_nonce_url(
				add_query_arg( array( 'action' => 'ost_request_action', 'do' => $do, 'id' => (int) $r['id'] ), admin_url( 'admin-post.php' ) ),
				'ost_request_action_' . (int) $r['id']
			);
			$cls = 'assign_lead' === $do ? 'button button-primary' : ( 'handled' === $do ? 'button' : 'button-link-delete' );
			printf( '<a class="%s" href="%s">%s</a> ', esc_attr( $cls ), esc_url( $url ), esc_html( $labels[ $do ] ) );
		}
		echo '</p>';
	}

	protected static function volunteer_actions( array $r ): void {
		$task = OST_Store::find_task( (int) ( $r['task_id'] ?? 0 ) );
		if ( $task ) {
			$url = add_query_arg( array( 'page' => 'ost-task-edit', 'id' => (int) $task['id'] ), admin_url( 'admin.php' ) );
			/* translators: 1: task number, 2: task title */
			echo '<p>' . esc_html__( 'Offer to help with:', 'opensiddur-tasks' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html( sprintf( '#%1$d %2$s', (int) $task['id'], $task['title'] ) ) . '</a>';
			$lead = trim( $task['lead']['name'] ?? '' );
			if ( '' !== $lead ) {
				/* translators: %s: name */
				echo ' — <em>' . esc_html( sprintf( __( 'current lead: %s', 'opensiddur-tasks' ), $lead ) ) . '</em>';
			}
			echo '</p>';
			self::request_buttons( $r, array( 'assign_lead', 'handled', 'spam', 'delete' ) );
		} else {
			echo '<p>' . esc_html__( 'The task this offer was for no longer exists.', 'opensiddur-tasks' ) . '</p>';
			self::request_buttons( $r, array( 'handled', 'spam', 'delete' ) );
		}
	}

	public static function save_task(): void {
		self::check( 'ost_save_task' );
		$id         = (int) ( $_POST['id'] ?? 0 );
		$request_id = (int) ( $_POST['request_id'] ?? 0 );
		$title      = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		if ( '' === $title ) {
			self::redirect( 'ost-task-edit', array_merge( $id ? array( 'id' => $id ) : array(), array( 'ost_err' => rawurlencode( __( 'A title is required.', 'opensiddur-tasks' ) ) ) ) );
		}
		$lead = self::parse_lead( wp_unslash( $_POST['lead'] ?? '' ) );

		$orig = sanitize_text_field( wp_unslash( $_POST['date_submitted_orig'] ?? '' ) );
		$date = sanitize_text_field( wp_unslash( $_POST['date_submitted'] ?? '' ) );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$date_submitted = ( substr( $orig, 0, 10 ) === $date ) ? $orig : $date . 'T00:00:00+00:00';
		} else {
			$date_submitted = $orig ?: gmdate( 'c' );
		}

		$cat    = sanitize_title( wp_unslash( $_POST['category'] ?? '' ) );
		$fields = array(
			'title'          => $title,
			'description'    => wp_kses_post( wp_unslash( $_POST['description'] ?? '' ) ),
			'category'       => $cat,
			'visible'        => ! empty( $_POST['visible'] ),
			'lead'           => $lead,
			'requested_by'   => sanitize_text_field( wp_unslash( $_POST['requested_by'] ?? '' ) ),
			'related_url'    => esc_url_raw( wp_unslash( $_POST['related_url'] ?? '' ) ),
			'date_submitted' => $date_submitted,
			'date_updated'   => gmdate( 'c' ),
		);
		$gh_url = esc_url_raw( trim( wp_unslash( $_POST['github_url'] ?? '' ) ) );
		if ( '' !== $gh_url && '' === OST_GitHub::key_from_url( $gh_url ) ) {
			self::redirect( 'ost-task-edit', array_merge( $id ? array( 'id' => $id ) : array(), array( 'ost_err' => rawurlencode( __( 'The GitHub issue must be an address like https://github.com/owner/repository/issues/123.', 'opensiddur-tasks' ) ) ) ) );
		}
		$fields['github'] = '' !== $gh_url ? array( 'url' => $gh_url ) : null;

		$status   = sanitize_key( $_POST['status'] ?? 'queued' );
		$position = 'top' === ( $_POST['position'] ?? '' ) ? 'top' : 'bottom';

		$result = OST_Store::update(
			OST_Store::TASKS,
			function ( &$data ) use ( $id, $fields, $status, $position, $request_id ) {
				if ( $id ) {
					foreach ( $data['tasks'] as &$t ) {
						if ( (int) $t['id'] === $id ) {
							$t = array_merge( $t, $fields );
							if ( empty( $t['github'] ) ) {
								unset( $t['github'] );
							}
							OST_Admin::apply_status_public( $t, $status );
							return $id;
						}
					}
					return new WP_Error( 'ost_missing', __( 'That task no longer exists.', 'opensiddur-tasks' ) );
				}
				$new = array_merge(
					array(
						'id'             => (int) $data['next_id'],
						'order'          => 'top' === $position ? 0 : PHP_INT_MAX,
						'status'         => 'queued',
						'date_added'     => gmdate( 'c' ),
						'date_completed' => null,
						'request_id'     => $request_id ?: null,
					),
					$fields
				);
				if ( empty( $new['github'] ) ) {
					unset( $new['github'] );
				}
				OST_Admin::apply_status_public( $new, $status );
				$data['tasks'][] = $new;
				$data['next_id'] = (int) $data['next_id'] + 1;
				if ( 'top' === $position ) {
					// Put it first among active tasks, not above finished ones.
					$data['tasks'] = OST_Store::move( $data['tasks'], $new['id'], 'top' );
				}
				return $new['id'];
			}
		);
		if ( is_wp_error( $result ) ) {
			self::fail( $result, 'ost-task-edit', $id ? array( 'id' => $id ) : array() );
		}

		if ( $request_id && ! $id ) {
			OST_Store::update(
				OST_Store::REQUESTS,
				function ( &$data ) use ( $request_id, $result ) {
					foreach ( $data['requests'] as &$r ) {
						if ( (int) $r['id'] === $request_id ) {
							$r['status']          = 'approved';
							$r['task_id_created'] = (int) $result;
						}
					}
					return true;
				}
			);
			self::redirect( 'ost-requests', array( 'ost_msg' => 'approved' ) );
		}
		self::redirect( 'ost-tasks', array( 'ost_msg' => $id ? 'saved' : 'created' ) );
	}

	/** Public wrapper so closures can call it. */
	public static function apply_status_public( array &$task, string $status ): void {
		self::apply_status( $task, $status );
	}

	/* ---------------------------------------------------------------------
	 * Requests inbox
	 * ------------------------------------------------------------------ */

	public static function page_requests(): void {
		$table = new OST_Requests_Table();
		$table->prepare_items();
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Requests', 'opensiddur-tasks' ) . '</h1><hr class="wp-header-end">';
		echo '<p>' . esc_html__( 'Submissions from the public request form. Names and contact details here are private: they are kept in requests.json, which is not copied to GitHub. Open a request to edit it into a task.', 'opensiddur-tasks' ) . '</p>';
		$table->views();
		echo '<form method="get"><input type="hidden" name="page" value="ost-requests">';
		printf( '<input type="hidden" name="view" value="%s">', esc_attr( sanitize_key( $_GET['view'] ?? 'new' ) ) );
		$table->search_box( __( 'Search titles', 'opensiddur-tasks' ), 'ost-request' );
		$table->display();
		echo '</form></div>';
	}

	public static function bulk_requests(): void {
		$table  = new OST_Requests_Table();
		$action = $table->current_action();
		if ( ! $action || empty( $_GET['ids'] ) ) {
			return;
		}
		self::check( 'bulk-requests' );
		$ids    = array_map( 'intval', (array) $_GET['ids'] );
		$result = self::change_requests( $ids, $action );
		self::fail( $result, 'ost-requests' );
		self::redirect( 'ost-requests', array( 'ost_msg' => 'handled' === $action ? 'updated' : 'deleted' ) );
	}

	protected static function change_requests( array $ids, string $do ) {
		return OST_Store::update(
			OST_Store::REQUESTS,
			function ( &$data ) use ( $ids, $do ) {
				if ( 'delete' === $do || 'spam' === $do ) {
					$data['requests'] = array_values( array_filter( $data['requests'], fn( $r ) => ! in_array( (int) $r['id'], $ids, true ) ) );
					return true;
				}
				if ( 'handled' !== $do ) {
					return false;
				}
				foreach ( $data['requests'] as &$r ) {
					if ( in_array( (int) $r['id'], $ids, true ) ) {
						$r['status'] = 'handled';
					}
				}
				return true;
			}
		);
	}

	public static function request_action(): void {
		$id = (int) ( $_GET['id'] ?? 0 );
		self::check( 'ost_request_action_' . $id );
		$do = sanitize_key( $_GET['do'] ?? '' );

		if ( 'assign_lead' === $do ) {
			$r = OST_Store::find_request( $id );
			if ( ! $r ) {
				self::redirect( 'ost-requests' );
			}
			$task_id = (int) ( $r['task_id'] ?? 0 );
			$name    = $r['name'] ?: __( 'Volunteer', 'opensiddur-tasks' );
			$result  = OST_Store::update(
				OST_Store::TASKS,
				function ( &$data ) use ( $task_id, $name ) {
					foreach ( $data['tasks'] as &$t ) {
						if ( (int) $t['id'] === $task_id ) {
							$t['lead']         = array( 'name' => $name, 'user_id' => 0 );
							$t['date_updated'] = gmdate( 'c' );
							return true;
						}
					}
					return false;
				}
			);
			self::fail( $result, 'ost-requests' );
			OST_Store::update(
				OST_Store::REQUESTS,
				function ( &$data ) use ( $id, $task_id ) {
					foreach ( $data['requests'] as &$req ) {
						if ( (int) $req['id'] === $id ) {
							$req['status']          = 'approved';
							$req['task_id_created'] = $task_id;
						}
					}
					return true;
				}
			);
			self::redirect( 'ost-requests', array( 'ost_msg' => 'lead' ) );
		}

		$result = self::change_requests( array( $id ), $do );
		self::fail( $result, 'ost-requests' );
		self::redirect( 'ost-requests', array( 'ost_msg' => 'handled' === $do ? 'updated' : 'deleted' ) );
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	public static function page_settings(): void {
		$lines = array();
		foreach ( OST_Store::categories() as $c ) {
			$lines[] = $c['slug'] . ' | ' . $c['name'] . ( ! empty( $c['description'] ) ? ' | ' . $c['description'] : '' );
		}
		$turnstile = defined( 'OPENSIDDUR_TURNSTILE_SITE_KEY' ) && defined( 'OPENSIDDUR_TURNSTILE_SECRET_KEY' );
		$copy      = OST_Store::repo_copy_path();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Task settings', 'opensiddur-tasks' ); ?></h1>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ost_save_settings">
				<?php wp_nonce_field( 'ost_save_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ost-cats"><?php esc_html_e( 'Categories', 'opensiddur-tasks' ); ?></label></th>
						<td><textarea id="ost-cats" name="categories" rows="8" class="large-text code"><?php echo esc_textarea( implode( "\n", $lines ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One per line, as “slug | Label | What it means” (the meaning is optional, and so is the slug: a line can be just a label). The meaning appears when visitors point at a category, and in the “What the categories mean” legend. Changing a slug does not update tasks already filed under the old one.', 'opensiddur-tasks' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="ost-reqpage"><?php esc_html_e( 'Request form page', 'opensiddur-tasks' ); ?></label></th>
						<td><input type="url" id="ost-reqpage" name="request_page" class="large-text" value="<?php echo esc_attr( get_option( 'ost_request_page', '' ) ); ?>">
						<p class="description"><?php esc_html_e( 'Address of the page with [opensiddur_task_request]. The task list links its “Volunteer for this” buttons and “Make a request” link here.', 'opensiddur-tasks' ); ?></p></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Status', 'opensiddur-tasks' ); ?></h2>
			<table class="widefat striped ost-status-table">
				<tr><th><?php esc_html_e( 'Data folder', 'opensiddur-tasks' ); ?></th><td><code><?php echo esc_html( OST_Store::dir() ); ?></code>
					<?php echo OST_Store::ensure_dir() ? '✓' : '<strong>' . esc_html__( 'not writable', 'opensiddur-tasks' ) . '</strong>'; ?>
					<?php if ( OST_Store::using_fallback_dir() ) : ?>
						<br><span class="description"><?php esc_html_e( 'Inside uploads, so UpdraftPlus backs it up and plugin updates leave it alone. An .htaccess file blocks downloads of everything here except tasks.json.', 'opensiddur-tasks' ); ?></span>
						<br><?php esc_html_e( 'Public address:', 'opensiddur-tasks' ); ?> <a href="<?php echo esc_url( OST_Store::tasks_url() ); ?>"><?php echo esc_html( OST_Store::tasks_url() ); ?></a>
					<?php endif; ?>
				</td></tr>
				<tr><th><?php esc_html_e( 'GitHub copy of tasks.json', 'opensiddur-tasks' ); ?></th><td><?php esc_html_e( 'Made by the nightly sync script (scripts/sync-json-to-github.sh), which commits it as tasks/tasks.json.', 'opensiddur-tasks' ); ?>
					<?php if ( $copy ) : ?><br><?php esc_html_e( 'Also copied on every save to:', 'opensiddur-tasks' ); ?> <code><?php echo esc_html( $copy ); ?></code><?php endif; ?></td></tr>
				<tr><th><?php esc_html_e( 'Cloudflare Turnstile', 'opensiddur-tasks' ); ?></th><td><?php echo $turnstile ? esc_html__( 'On', 'opensiddur-tasks' ) : esc_html__( 'Off — the form relies on the honeypot, timing check and rate limit only. Define OPENSIDDUR_TURNSTILE_SITE_KEY and OPENSIDDUR_TURNSTILE_SECRET_KEY in wp-config.php to turn it on.', 'opensiddur-tasks' ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Shortcodes', 'opensiddur-tasks' ); ?></th><td><code>[opensiddur_task_request]</code> <code>[opensiddur_tasks]</code> <code>[opensiddur_tasks status="done"]</code></td></tr>
			</table>
			<?php self::github_section(); ?>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * GitHub sync settings
	 * ------------------------------------------------------------------ */

	protected static function github_section(): void {
		$g     = OST_GitHub::settings();
		$last  = get_option( OST_GitHub::LAST, array() );
		$next  = wp_next_scheduled( OST_GitHub::HOOK );
		$labels = array();
		foreach ( $g['labels'] as $label => $cat ) {
			$labels[] = $label . ' | ' . $cat;
		}
		$leads = array();
		foreach ( $g['leads'] as $login => $lead ) {
			$leads[] = $login . ' | ' . self::lead_value( $lead );
		}
		?>
		<h2 id="github"><?php esc_html_e( 'GitHub sync', 'opensiddur-tasks' ); ?></h2>
		<p><?php esc_html_e( 'Once a night, labelled issues in these repositories become tasks, and tasks linked to an issue follow it: closed as completed → Done, closed as not planned → Declined, reopened → In progress. A new task’s title, description, category, lead and visibility are set once, when it is created; the sync never overwrites your edits, and an open issue never changes the status of an active task.', 'opensiddur-tasks' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ost_save_github">
			<?php wp_nonce_field( 'ost_save_github' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Nightly sync', 'opensiddur-tasks' ); ?></th>
					<td><label><input type="checkbox" name="enabled" value="1" <?php checked( $g['enabled'] ); ?>> <?php esc_html_e( 'Sync with GitHub every night', 'opensiddur-tasks' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="ost-gh-repos"><?php esc_html_e( 'Repositories', 'opensiddur-tasks' ); ?></label></th>
					<td><textarea id="ost-gh-repos" name="repos" rows="3" class="large-text code"><?php echo esc_textarea( implode( "\n", $g['repos'] ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One per line, as owner/repository.', 'opensiddur-tasks' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="ost-gh-labels"><?php esc_html_e( 'Labels', 'opensiddur-tasks' ); ?></label></th>
					<td><textarea id="ost-gh-labels" name="labels" rows="3" class="large-text code"><?php echo esc_textarea( implode( "\n", $labels ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One per line, as “label | category slug”. Open issues with the label become tasks in that category.', 'opensiddur-tasks' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="ost-gh-leads"><?php esc_html_e( 'Leads', 'opensiddur-tasks' ); ?></label></th>
					<td><textarea id="ost-gh-leads" name="leads" rows="3" class="large-text code"><?php echo esc_textarea( implode( "\n", $leads ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One per line, as “GitHub username | lead”, where the lead is written as in the lead box: “Name (user ID)” or a plain name. The issue’s assignee, or else its author, becomes the lead of a new task; anyone not listed leaves it as “Help wanted”.', 'opensiddur-tasks' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'New tasks', 'opensiddur-tasks' ); ?></th>
					<td><label><input type="checkbox" name="new_visible" value="1" <?php checked( $g['new_visible'] ); ?>> <?php esc_html_e( 'Show new tasks from GitHub on the public lists right away', 'opensiddur-tasks' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="ost-gh-ignored"><?php esc_html_e( 'Ignored issues', 'opensiddur-tasks' ); ?></label></th>
					<td><textarea id="ost-gh-ignored" name="ignored" rows="3" class="large-text code"><?php echo esc_textarea( implode( "\n", $g['ignored'] ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Issues that never become tasks, one per line, as owner/repository#number. Deleting a task linked to an issue adds the issue here, so the sync does not bring it back.', 'opensiddur-tasks' ); ?></p></td>
				</tr>
			</table>
			<?php submit_button( __( 'Save GitHub settings', 'opensiddur-tasks' ) ); ?>
		</form>

		<h3><?php esc_html_e( 'Last sync', 'opensiddur-tasks' ); ?></h3>
		<?php
		if ( empty( $last['time'] ) ) {
			echo '<p>' . esc_html__( 'Not run yet.', 'opensiddur-tasks' ) . '</p>';
		} else {
			echo '<p>' . esc_html( wp_date( 'Y-m-d H:i', strtotime( $last['time'] ) ) ) . '</p><ul class="ul-disc">';
			$parts = array(
				'created'  => __( 'Added', 'opensiddur-tasks' ),
				'closed'   => __( 'Marked done', 'opensiddur-tasks' ),
				'declined' => __( 'Marked declined', 'opensiddur-tasks' ),
				'reopened' => __( 'Reopened', 'opensiddur-tasks' ),
				'errors'   => __( 'Errors', 'opensiddur-tasks' ),
			);
			$any = false;
			foreach ( $parts as $k => $label ) {
				if ( ! empty( $last[ $k ] ) ) {
					$any = true;
					echo '<li><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( implode( '; ', $last[ $k ] ) ) . '</li>';
				}
			}
			if ( ! $any ) {
				echo '<li>' . esc_html__( 'No changes.', 'opensiddur-tasks' ) . '</li>';
			}
			echo '</ul>';
		}
		if ( $next ) {
			echo '<p>' . esc_html( sprintf( __( 'Next nightly sync: %s', 'opensiddur-tasks' ), wp_date( 'Y-m-d H:i', $next ) ) ) . '</p>';
		}
		$sync = wp_nonce_url( admin_url( 'admin-post.php?action=ost_github_sync' ), 'ost_github_sync' );
		printf( '<p><a class="button" href="%s">%s</a></p>', esc_url( $sync ), esc_html__( 'Sync now', 'opensiddur-tasks' ) );
	}

	public static function save_github(): void {
		self::check( 'ost_save_github' );
		$lines = fn( string $field ) => array_values( array_filter( array_map( 'trim', preg_split( '/\R/', (string) wp_unslash( $_POST[ $field ] ?? '' ) ) ), 'strlen' ) );

		$repos = array();
		foreach ( $lines( 'repos' ) as $line ) {
			if ( preg_match( '#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $line ) ) {
				$repos[] = $line;
			}
		}
		$labels = array();
		foreach ( $lines( 'labels' ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$label = sanitize_text_field( $parts[0] );
			if ( '' !== $label ) {
				$labels[ $label ] = sanitize_title( $parts[1] ?? '' );
			}
		}
		$leads = array();
		foreach ( $lines( 'leads' ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$login = preg_replace( '/[^A-Za-z0-9-]/', '', $parts[0] );
			if ( '' !== $login && isset( $parts[1] ) ) {
				$leads[ $login ] = self::parse_lead( $parts[1] );
			}
		}
		$ignored = array();
		foreach ( $lines( 'ignored' ) as $line ) {
			if ( preg_match( '#^([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)\#(\d+)$#', $line, $m ) ) {
				$ignored[] = strtolower( $m[1] ) . '#' . (int) $m[2];
			}
		}
		OST_GitHub::save_settings(
			array(
				'enabled'     => ! empty( $_POST['enabled'] ),
				'repos'       => $repos,
				'labels'      => $labels,
				'leads'       => $leads,
				'new_visible' => ! empty( $_POST['new_visible'] ),
				'ignored'     => array_values( array_unique( $ignored ) ),
			)
		);
		wp_safe_redirect( add_query_arg( array( 'page' => 'ost-settings', 'ost_msg' => 'settings' ), admin_url( 'admin.php' ) ) . '#github' );
		exit;
	}

	public static function github_sync_now(): void {
		self::check( 'ost_github_sync' );
		OST_GitHub::run( true );
		wp_safe_redirect( add_query_arg( array( 'page' => 'ost-settings', 'ost_msg' => 'synced' ), admin_url( 'admin.php' ) ) . '#github' );
		exit;
	}

	public static function save_settings(): void {
		self::check( 'ost_save_settings' );
		update_option( 'ost_request_page', esc_url_raw( wp_unslash( $_POST['request_page'] ?? '' ) ), false );

		$cats = array();
		$seen = array();
		foreach ( preg_split( '/\R/', (string) wp_unslash( $_POST['categories'] ?? '' ) ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$desc = '';
			if ( str_contains( $line, '|' ) ) {
				$parts = array_map( 'trim', explode( '|', $line, 3 ) );
				$slug  = $parts[0];
				$name  = $parts[1];
				$desc  = $parts[2] ?? '';
			} else {
				$slug = '';
				$name = $line;
			}
			$name = sanitize_text_field( $name );
			$desc = sanitize_text_field( $desc );
			$slug = sanitize_title( $slug ?: $name );
			if ( '' === $slug || isset( $seen[ $slug ] ) ) {
				continue;
			}
			$seen[ $slug ] = true;
			$cats[]        = array_filter( array( 'slug' => $slug, 'name' => $name ?: $slug, 'description' => $desc ), 'strlen' );
		}
		$result = OST_Store::update(
			OST_Store::TASKS,
			function ( &$data ) use ( $cats ) {
				$data['categories'] = $cats ?: OST_Store::default_categories();
				return true;
			}
		);
		self::fail( $result, 'ost-settings' );
		self::redirect( 'ost-settings', array( 'ost_msg' => 'settings' ) );
	}
}
