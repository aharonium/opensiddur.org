<?php
/**
 * Admin list of tasks: sortable columns, title search, lead/category filters,
 * status views, priority moves and bulk actions.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class OST_Tasks_Table extends WP_List_Table {

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'task',
				'plural'   => 'tasks',
				'ajax'     => false,
			)
		);
	}

	public function get_columns() {
		return array(
			'cb'             => '<input type="checkbox" />',
			'order'          => __( 'Priority', 'opensiddur-tasks' ),
			'title'          => __( 'Title', 'opensiddur-tasks' ),
			'category'       => __( 'Category', 'opensiddur-tasks' ),
			'lead'           => __( 'Lead', 'opensiddur-tasks' ),
			'status'         => __( 'Status', 'opensiddur-tasks' ),
			'visible'        => __( 'Visible', 'opensiddur-tasks' ),
			'date_submitted' => __( 'Submitted', 'opensiddur-tasks' ),
			'date_updated'   => __( 'Updated', 'opensiddur-tasks' ),
		);
	}

	protected function get_sortable_columns() {
		return array(
			'order'          => array( 'order', false ),
			'title'          => array( 'title', false ),
			'category'       => array( 'category', false ),
			'lead'           => array( 'lead', false ),
			'status'         => array( 'status', false ),
			'visible'        => array( 'visible', false ),
			'date_submitted' => array( 'date_submitted', true ),
			'date_updated'   => array( 'date_updated', true ),
		);
	}

	protected function get_bulk_actions() {
		$actions = array(
			'show'   => __( 'Make visible', 'opensiddur-tasks' ),
			'hide'   => __( 'Hide', 'opensiddur-tasks' ),
		);
		foreach ( OST_Store::statuses() as $k => $label ) {
			/* translators: %s: status name */
			$actions[ 'status_' . $k ] = sprintf( __( 'Set status: %s', 'opensiddur-tasks' ), $label );
		}
		$actions['set_lead']     = __( 'Set lead (box below)', 'opensiddur-tasks' );
		$actions['set_category'] = __( 'Set category (box below)', 'opensiddur-tasks' );
		$actions['delete']       = __( 'Delete', 'opensiddur-tasks' );
		return $actions;
	}

	/** Status views above the table. */
	protected function get_views() {
		$all     = OST_Store::read( OST_Store::TASKS )['tasks'];
		$current = sanitize_key( $_GET['view'] ?? 'active' );
		$counts  = array( 'active' => 0, 'all' => count( $all ), 'hidden' => 0 );
		foreach ( OST_Store::statuses() as $k => $l ) {
			$counts[ $k ] = 0;
		}
		foreach ( $all as $t ) {
			$counts[ $t['status'] ] = ( $counts[ $t['status'] ] ?? 0 ) + 1;
			if ( OST_Store::is_active( $t ) ) {
				++$counts['active'];
			}
			if ( empty( $t['visible'] ) ) {
				++$counts['hidden'];
			}
		}
		$labels = array_merge(
			array( 'active' => __( 'Active', 'opensiddur-tasks' ) ),
			OST_Store::statuses(),
			array(
				'hidden' => __( 'Hidden', 'opensiddur-tasks' ),
				'all'    => __( 'All', 'opensiddur-tasks' ),
			)
		);
		$views = array();
		foreach ( $labels as $k => $label ) {
			$url         = add_query_arg( array( 'page' => 'ost-tasks', 'view' => $k ), admin_url( 'admin.php' ) );
			$views[ $k ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( $url ),
				$current === $k ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				$counts[ $k ] ?? 0
			);
		}
		return $views;
	}

	/** Lead and category filters. */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$leads = array();
		foreach ( OST_Store::read( OST_Store::TASKS )['tasks'] as $t ) {
			$name = trim( $t['lead']['name'] ?? '' );
			if ( '' !== $name ) {
				$leads[ $name ] = true;
			}
		}
		ksort( $leads, SORT_NATURAL | SORT_FLAG_CASE );
		$lead = sanitize_text_field( wp_unslash( $_GET['lead'] ?? '' ) );
		$cat  = sanitize_key( $_GET['category'] ?? '' );
		echo '<div class="alignleft actions">';
		echo '<label class="screen-reader-text" for="ost-filter-lead">' . esc_html__( 'Filter by lead', 'opensiddur-tasks' ) . '</label>';
		echo '<select name="lead" id="ost-filter-lead"><option value="">' . esc_html__( 'All leads', 'opensiddur-tasks' ) . '</option>';
		printf( '<option value="__none"%s>%s</option>', selected( $lead, '__none', false ), esc_html__( '— No lead (help wanted) —', 'opensiddur-tasks' ) );
		foreach ( array_keys( $leads ) as $name ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $name ), selected( $lead, $name, false ), esc_html( $name ) );
		}
		echo '</select>';
		echo '<label class="screen-reader-text" for="ost-filter-cat">' . esc_html__( 'Filter by category', 'opensiddur-tasks' ) . '</label>';
		echo '<select name="category" id="ost-filter-cat"><option value="">' . esc_html__( 'All categories', 'opensiddur-tasks' ) . '</option>';
		foreach ( OST_Store::categories() as $c ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $c['slug'] ), selected( $cat, $c['slug'], false ), esc_html( $c['name'] ) );
		}
		echo '</select>';
		submit_button( __( 'Filter', 'opensiddur-tasks' ), '', 'filter_action', false );
		echo '</div>';

		echo '<div class="ost-bulk-fields">';
		echo '<label for="ost-bulk-lead">' . esc_html__( 'Lead for “Set lead”:', 'opensiddur-tasks' ) . '</label> ';
		echo OST_Admin::lead_input( 'bulk_lead', '', 'ost-bulk-lead' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
		echo ' <label for="ost-bulk-cat">' . esc_html__( 'Category for “Set category”:', 'opensiddur-tasks' ) . '</label> ';
		echo '<select name="bulk_category" id="ost-bulk-cat"><option value="">' . esc_html__( '— None —', 'opensiddur-tasks' ) . '</option>';
		foreach ( OST_Store::categories() as $c ) {
			printf( '<option value="%s">%s</option>', esc_attr( $c['slug'] ), esc_html( $c['name'] ) );
		}
		echo '</select> ';
		printf(
			'<label class="ost-bulk-all"><input type="checkbox" name="bulk_all" value="1"> %s</label>',
			/* translators: %d: number of tasks */
			esc_html( sprintf( __( 'Apply to all %d tasks matching the current view and filters, not just the ticked ones', 'opensiddur-tasks' ), $this->get_pagination_arg( 'total_items' ) ) )
		);
		echo '</div>';
	}

	/** Tasks matching the current view, search and filters (from the query string). */
	public static function filtered_tasks(): array {
		$tasks  = OST_Store::sort_by_order( OST_Store::read( OST_Store::TASKS )['tasks'] );
		$view   = sanitize_key( $_GET['view'] ?? 'active' );
		$search = trim( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) );
		$lead   = sanitize_text_field( wp_unslash( $_GET['lead'] ?? '' ) );
		$cat    = sanitize_key( $_GET['category'] ?? '' );

		return array_values(
			array_filter(
				$tasks,
				function ( $t ) use ( $view, $search, $lead, $cat ) {
					if ( 'active' === $view && ! OST_Store::is_active( $t ) ) {
						return false;
					}
					if ( 'hidden' === $view && ! empty( $t['visible'] ) ) {
						return false;
					}
					if ( isset( OST_Store::statuses()[ $view ] ) && $t['status'] !== $view ) {
						return false;
					}
					if ( '' !== $search && false === mb_stripos( $t['title'], $search ) ) {
						return false;
					}
					$name = trim( $t['lead']['name'] ?? '' );
					if ( '__none' === $lead && '' !== $name ) {
						return false;
					}
					if ( '' !== $lead && '__none' !== $lead && $name !== $lead ) {
						return false;
					}
					if ( '' !== $cat && ( $t['category'] ?? '' ) !== $cat ) {
						return false;
					}
					return true;
				}
			)
		);
	}

	public function prepare_items() {
		$tasks = self::filtered_tasks();

		$orderby = sanitize_key( $_GET['orderby'] ?? 'order' );
		$order   = 'desc' === strtolower( $_GET['order'] ?? '' ) ? -1 : 1;
		$statusn = array_flip( array_keys( OST_Store::statuses() ) );
		usort(
			$tasks,
			function ( $a, $b ) use ( $orderby, $order, $statusn ) {
				switch ( $orderby ) {
					case 'title':
						$c = strnatcasecmp( $a['title'], $b['title'] );
						break;
					case 'category':
						$c = strnatcasecmp( OST_Store::category_name( $a['category'] ?? '' ), OST_Store::category_name( $b['category'] ?? '' ) );
						break;
					case 'lead':
						$c = strnatcasecmp( $a['lead']['name'] ?? '', $b['lead']['name'] ?? '' );
						break;
					case 'status':
						$c = ( $statusn[ $a['status'] ] ?? 9 ) <=> ( $statusn[ $b['status'] ] ?? 9 );
						break;
					case 'visible':
						$c = (int) ! empty( $a['visible'] ) <=> (int) ! empty( $b['visible'] );
						break;
					case 'date_submitted':
					case 'date_updated':
						$c = strcmp( $a[ $orderby ] ?? '', $b[ $orderby ] ?? '' );
						break;
					default:
						$c = 0;
				}
				return ( $c ?: ( $a['order'] <=> $b['order'] ) ) * $order;
			}
		);

		$per_page = $this->get_items_per_page( 'ost_tasks_per_page', 50 );
		$total    = count( $tasks );
		$this->set_pagination_args( array( 'total_items' => $total, 'per_page' => $per_page ) );
		$this->items           = array_slice( $tasks, ( $this->get_pagenum() - 1 ) * $per_page, $per_page );
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'title' );
	}

	/** Quick-edit forms live outside the list's own form; the row's fields point to them. */
	protected array $quick_forms = array();

	public function single_row( $item ) {
		$id = (int) $item['id'];
		echo '<tr id="task-' . $id . '">';
		$this->single_row_columns( $item );
		echo '</tr>';

		$form = 'ost-qe-' . $id;
		$cols = count( $this->get_columns() );
		echo '<tr class="ost-quick-row" id="ost-quick-' . $id . '" hidden><td colspan="' . (int) $cols . '"><fieldset class="ost-quick-fields">';
		printf( '<legend>%s</legend>', esc_html( sprintf( __( 'Quick edit task #%d', 'opensiddur-tasks' ), $id ) ) );
		printf(
			'<label>%s <input type="text" name="title" value="%s" class="large-text" maxlength="200" form="%s"></label>',
			esc_html__( 'Title', 'opensiddur-tasks' ),
			esc_attr( $item['title'] ),
			esc_attr( $form )
		);
		echo '<div class="ost-quick-line">';
		echo '<label>' . esc_html__( 'Lead', 'opensiddur-tasks' ) . ' ' . OST_Admin::lead_input( 'lead', OST_Admin::lead_value( $item['lead'] ?? array() ), '', $form ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
		echo '<label>' . esc_html__( 'Status', 'opensiddur-tasks' ) . ' <select name="status" form="' . esc_attr( $form ) . '">';
		foreach ( OST_Store::statuses() as $k => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $item['status'], $k, false ), esc_html( $label ) );
		}
		echo '</select></label>';
		echo '<label>' . esc_html__( 'Category', 'opensiddur-tasks' ) . ' <select name="category" form="' . esc_attr( $form ) . '"><option value="">' . esc_html__( '— None —', 'opensiddur-tasks' ) . '</option>';
		foreach ( OST_Store::categories() as $c ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $c['slug'] ), selected( $item['category'] ?? '', $c['slug'], false ), esc_html( $c['name'] ) );
		}
		echo '</select></label>';
		printf(
			'<label><input type="checkbox" name="visible" value="1" form="%s"%s> %s</label>',
			esc_attr( $form ),
			checked( ! empty( $item['visible'] ), true, false ),
			esc_html__( 'Visible', 'opensiddur-tasks' )
		);
		echo '</div><p>';
		printf( '<button type="submit" class="button button-primary" form="%s">%s</button> ', esc_attr( $form ), esc_html__( 'Save', 'opensiddur-tasks' ) );
		printf( '<button type="button" class="button ost-quick-cancel" data-id="%d">%s</button>', $id, esc_html__( 'Cancel', 'opensiddur-tasks' ) );
		echo '</p></fieldset></td></tr>';

		$this->quick_forms[] = $id;
	}

	public function print_quick_forms(): void {
		$back = remove_query_arg( array( 'ost_msg', 'ost_err' ), wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );
		foreach ( $this->quick_forms as $id ) {
			printf( '<form id="ost-qe-%d" method="post" action="%s" hidden>', (int) $id, esc_url( admin_url( 'admin-post.php' ) ) );
			echo '<input type="hidden" name="action" value="ost_quick_edit">';
			printf( '<input type="hidden" name="id" value="%d">', (int) $id );
			printf( '<input type="hidden" name="return_to" value="%s">', esc_attr( $back ) );
			wp_nonce_field( 'ost_quick_edit_' . $id, '_wpnonce', false );
			echo '</form>';
		}
	}

	public function no_items() {
		esc_html_e( 'No tasks found.', 'opensiddur-tasks' );
	}

	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="ids[]" value="%d" />', (int) $item['id'] );
	}

	protected function action_url( string $do, int $id ): string {
		return wp_nonce_url(
			add_query_arg( array( 'action' => 'ost_task_action', 'do' => $do, 'id' => $id ), admin_url( 'admin-post.php' ) ),
			'ost_task_action_' . $id
		);
	}

	protected function column_order( $item ) {
		$id  = (int) $item['id'];
		$out = '<strong>' . (int) $item['order'] . '</strong><div class="ost-move">';
		foreach ( array( 'top' => '⤒', 'up' => '↑', 'down' => '↓', 'bottom' => '⤓' ) as $do => $glyph ) {
			$labels = array(
				'top'    => __( 'Move to top', 'opensiddur-tasks' ),
				'up'     => __( 'Move up', 'opensiddur-tasks' ),
				'down'   => __( 'Move down', 'opensiddur-tasks' ),
				'bottom' => __( 'Move to bottom', 'opensiddur-tasks' ),
			);
			$out   .= sprintf( '<a href="%s" title="%s" aria-label="%2$s">%s</a>', esc_url( $this->action_url( $do, $id ) ), esc_attr( $labels[ $do ] ), $glyph );
		}
		return $out . '</div>';
	}

	protected function column_title( $item ) {
		$id   = (int) $item['id'];
		$edit = add_query_arg( array( 'page' => 'ost-task-edit', 'id' => $id ), admin_url( 'admin.php' ) );
		$out  = sprintf( '<strong><a class="row-title" href="%s">%s</a></strong>', esc_url( $edit ), esc_html( $item['title'] ) );
		if ( ! empty( $item['requested_by'] ) ) {
			/* translators: %s: name */
			$out .= '<br><span class="description">' . esc_html( sprintf( __( 'Requested by %s', 'opensiddur-tasks' ), $item['requested_by'] ) ) . '</span>';
		}
		$actions = array(
			'edit'   => sprintf( '<a href="%s">%s</a>', esc_url( $edit ), esc_html__( 'Edit', 'opensiddur-tasks' ) ),
			'quick'  => sprintf( '<a href="%s" class="ost-quick-link" data-id="%d">%s</a>', esc_url( $edit ), $id, esc_html__( 'Quick edit', 'opensiddur-tasks' ) ),
			'toggle' => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $this->action_url( 'toggle', $id ) ),
				empty( $item['visible'] ) ? esc_html__( 'Show', 'opensiddur-tasks' ) : esc_html__( 'Hide', 'opensiddur-tasks' )
			),
			'delete' => sprintf(
				'<a href="%s" class="submitdelete" onclick="return confirm(\'%s\');">%s</a>',
				esc_url( $this->action_url( 'delete', $id ) ),
				esc_js( __( 'Delete this task permanently?', 'opensiddur-tasks' ) ),
				esc_html__( 'Delete', 'opensiddur-tasks' )
			),
		);
		return $out . $this->row_actions( $actions );
	}

	protected function column_category( $item ) {
		$slug = $item['category'] ?? '';
		$desc = OST_Store::category_description( $slug );
		return $desc
			? '<span title="' . esc_attr( $desc ) . '" style="border-bottom:1px dotted;cursor:help">' . esc_html( OST_Store::category_name( $slug ) ) . '</span>'
			: esc_html( OST_Store::category_name( $slug ) );
	}

	protected function column_lead( $item ) {
		$name = trim( $item['lead']['name'] ?? '' );
		return '' === $name ? '<em class="ost-help-wanted">' . esc_html__( 'Help wanted', 'opensiddur-tasks' ) . '</em>' : esc_html( $name );
	}

	protected function column_status( $item ) {
		$label = OST_Store::statuses()[ $item['status'] ] ?? $item['status'];
		return sprintf( '<span class="ost-status ost-status-%s">%s</span>', esc_attr( $item['status'] ), esc_html( $label ) );
	}

	protected function column_visible( $item ) {
		return empty( $item['visible'] )
			? '<span class="dashicons dashicons-hidden" title="' . esc_attr__( 'Hidden', 'opensiddur-tasks' ) . '"></span>'
			: '<span class="dashicons dashicons-visibility" title="' . esc_attr__( 'Visible', 'opensiddur-tasks' ) . '"></span>';
	}

	protected function column_default( $item, $column ) {
		if ( str_starts_with( $column, 'date_' ) ) {
			return OST_Admin::format_date( $item[ $column ] ?? '' );
		}
		return esc_html( (string) ( $item[ $column ] ?? '' ) );
	}
}
