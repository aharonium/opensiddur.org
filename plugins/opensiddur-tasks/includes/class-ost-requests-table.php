<?php
/**
 * Admin inbox of visitor requests and volunteer offers.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class OST_Requests_Table extends WP_List_Table {

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'request',
				'plural'   => 'requests',
				'ajax'     => false,
			)
		);
	}

	public static function request_statuses(): array {
		return array(
			'new'      => __( 'Awaiting review', 'opensiddur-tasks' ),
			'approved' => __( 'Approved', 'opensiddur-tasks' ),
			'handled'  => __( 'Handled', 'opensiddur-tasks' ),
		);
	}

	public function get_columns() {
		return array(
			'cb'        => '<input type="checkbox" />',
			'title'     => __( 'Title', 'opensiddur-tasks' ),
			'type'      => __( 'Type', 'opensiddur-tasks' ),
			'category'  => __( 'Category', 'opensiddur-tasks' ),
			'name'      => __( 'From', 'opensiddur-tasks' ),
			'status'    => __( 'Status', 'opensiddur-tasks' ),
			'submitted' => __( 'Submitted', 'opensiddur-tasks' ),
		);
	}

	protected function get_sortable_columns() {
		return array(
			'title'     => array( 'title', false ),
			'type'      => array( 'type', false ),
			'category'  => array( 'category', false ),
			'name'      => array( 'name', false ),
			'status'    => array( 'status', false ),
			'submitted' => array( 'submitted', true ),
		);
	}

	protected function get_bulk_actions() {
		return array(
			'handled' => __( 'Mark handled', 'opensiddur-tasks' ),
			'spam'    => __( 'Delete as spam', 'opensiddur-tasks' ),
			'delete'  => __( 'Delete', 'opensiddur-tasks' ),
		);
	}

	protected function get_views() {
		$all     = OST_Store::read( OST_Store::REQUESTS )['requests'];
		$current = sanitize_key( $_GET['view'] ?? 'new' );
		$counts  = array( 'all' => count( $all ) );
		foreach ( $all as $r ) {
			$counts[ $r['status'] ] = ( $counts[ $r['status'] ] ?? 0 ) + 1;
		}
		$views = array();
		foreach ( array_merge( self::request_statuses(), array( 'all' => __( 'All', 'opensiddur-tasks' ) ) ) as $k => $label ) {
			$url         = add_query_arg( array( 'page' => 'ost-requests', 'view' => $k ), admin_url( 'admin.php' ) );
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

	public function prepare_items() {
		$items  = OST_Store::read( OST_Store::REQUESTS )['requests'];
		$view   = sanitize_key( $_GET['view'] ?? 'new' );
		$search = trim( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) );
		$items  = array_filter(
			$items,
			fn( $r ) => ( 'all' === $view || $r['status'] === $view )
				&& ( '' === $search || false !== mb_stripos( $r['title'], $search ) )
		);
		$orderby = sanitize_key( $_GET['orderby'] ?? 'submitted' );
		$order   = 'asc' === strtolower( $_GET['order'] ?? '' ) ? 1 : -1;
		if ( ! in_array( $orderby, array( 'title', 'type', 'category', 'name', 'status', 'submitted' ), true ) ) {
			$orderby = 'submitted';
		}
		usort( $items, fn( $a, $b ) => strnatcasecmp( (string) ( $a[ $orderby ] ?? '' ), (string) ( $b[ $orderby ] ?? '' ) ) * $order );

		$per_page = 50;
		$this->set_pagination_args( array( 'total_items' => count( $items ), 'per_page' => $per_page ) );
		$this->items           = array_slice( $items, ( $this->get_pagenum() - 1 ) * $per_page, $per_page );
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'title' );
	}

	public function no_items() {
		esc_html_e( 'No requests here.', 'opensiddur-tasks' );
	}

	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="ids[]" value="%d" />', (int) $item['id'] );
	}

	protected function column_title( $item ) {
		$id     = (int) $item['id'];
		$review = add_query_arg( array( 'page' => 'ost-task-edit', 'request' => $id ), admin_url( 'admin.php' ) );
		$out    = sprintf( '<strong><a class="row-title" href="%s">%s</a></strong>', esc_url( $review ), esc_html( $item['title'] ) );
		$out   .= '<p class="ost-excerpt">' . esc_html( wp_trim_words( $item['description'] ?? '', 30 ) ) . '</p>';
		$del    = wp_nonce_url(
			add_query_arg( array( 'action' => 'ost_request_action', 'do' => 'delete', 'id' => $id ), admin_url( 'admin-post.php' ) ),
			'ost_request_action_' . $id
		);
		$spam   = wp_nonce_url(
			add_query_arg( array( 'action' => 'ost_request_action', 'do' => 'spam', 'id' => $id ), admin_url( 'admin-post.php' ) ),
			'ost_request_action_' . $id
		);
		$actions = array(
			'review' => sprintf( '<a href="%s">%s</a>', esc_url( $review ), esc_html__( 'Review', 'opensiddur-tasks' ) ),
			'spam'   => sprintf( '<a href="%s">%s</a>', esc_url( $spam ), esc_html__( 'Spam', 'opensiddur-tasks' ) ),
			'delete' => sprintf(
				'<a href="%s" class="submitdelete" onclick="return confirm(\'%s\');">%s</a>',
				esc_url( $del ),
				esc_js( __( 'Delete this request permanently?', 'opensiddur-tasks' ) ),
				esc_html__( 'Delete', 'opensiddur-tasks' )
			),
		);
		return $out . $this->row_actions( $actions );
	}

	protected function column_type( $item ) {
		if ( 'volunteer' === ( $item['type'] ?? '' ) ) {
			$task = OST_Store::find_task( (int) ( $item['task_id'] ?? 0 ) );
			/* translators: %s: task title */
			return esc_html( $task ? sprintf( __( 'Volunteer offer for “%s”', 'opensiddur-tasks' ), $task['title'] ) : __( 'Volunteer offer', 'opensiddur-tasks' ) );
		}
		return esc_html__( 'Request', 'opensiddur-tasks' );
	}

	protected function column_category( $item ) {
		return esc_html( OST_Store::category_name( $item['category'] ?? '' ) );
	}

	protected function column_name( $item ) {
		$out = esc_html( $item['name'] ?: '—' );
		if ( ! empty( $item['contact'] ) ) {
			$out .= '<br><span class="description">' . esc_html( $item['contact'] ) . '</span>';
		}
		return $out;
	}

	protected function column_status( $item ) {
		$label = self::request_statuses()[ $item['status'] ] ?? $item['status'];
		if ( 'approved' === $item['status'] && ! empty( $item['task_id_created'] ) ) {
			$url = add_query_arg( array( 'page' => 'ost-task-edit', 'id' => (int) $item['task_id_created'] ), admin_url( 'admin.php' ) );
			/* translators: %d: task number */
			return esc_html( $label ) . ' — <a href="' . esc_url( $url ) . '">' . esc_html( sprintf( __( 'task #%d', 'opensiddur-tasks' ), (int) $item['task_id_created'] ) ) . '</a>';
		}
		return esc_html( $label );
	}

	protected function column_submitted( $item ) {
		return OST_Admin::format_date( $item['submitted'] ?? '' );
	}

	protected function column_default( $item, $column ) {
		return esc_html( (string) ( $item[ $column ] ?? '' ) );
	}
}
