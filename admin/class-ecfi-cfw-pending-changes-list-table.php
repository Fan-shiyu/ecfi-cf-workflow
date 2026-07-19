<?php
/**
 * WP_List_Table subclass for the pending changes review dashboard.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Renders proposed foundation changes for admin review.
 */
class ECFI_CFW_Pending_Changes_List_Table extends WP_List_Table {

	/**
	 * @inheritdoc
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'pending-change',
				'plural'   => 'pending-changes',
				'ajax'     => false,
			)
		);
	}

	/**
	 * @inheritdoc
	 */
	public function ajax_user_can(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * @inheritdoc
	 */
	public function get_columns(): array {
		return array(
			'cb'                => '<input type="checkbox" />',
			'foundation_title'  => __( 'Foundation', 'ecfi-cf-workflow' ),
			'field_name'        => __( 'Field', 'ecfi-cf-workflow' ),
			'old_value'         => __( 'Current Value', 'ecfi-cf-workflow' ),
			'new_value'         => __( 'Proposed Value', 'ecfi-cf-workflow' ),
			'collaborator_name' => __( 'Submitted By', 'ecfi-cf-workflow' ),
			'submitted_at'      => __( 'Submitted', 'ecfi-cf-workflow' ),
			'status'            => __( 'Status', 'ecfi-cf-workflow' ),
		);
	}

	/**
	 * @inheritdoc
	 */
	protected function get_sortable_columns(): array {
		return array(
			'foundation_title'  => array( 'foundation_title', false ),
			'field_name'        => array( 'field_name', false ),
			'collaborator_name' => array( 'collaborator_name', false ),
			'submitted_at'      => array( 'submitted_at', true ),
		);
	}

	/**
	 * @inheritdoc
	 */
	protected function get_default_primary_column_name(): string {
		return 'foundation_title';
	}

	/**
	 * @inheritdoc
	 */
	protected function get_bulk_actions(): array {
		if ( 'pending' !== $this->get_current_status() ) {
			return array();
		}

		return array(
			'approve' => __( 'Approve', 'ecfi-cf-workflow' ),
			'reject'  => __( 'Reject', 'ecfi-cf-workflow' ),
		);
	}

	/**
	 * @inheritdoc
	 */
	public function get_views(): array {
		$current = $this->get_current_status();
		$base    = admin_url( 'admin.php?page=ecfi-cfw-review' );

		$labels = array(
			'pending'  => __( 'Pending', 'ecfi-cf-workflow' ),
			'approved' => __( 'Approved', 'ecfi-cf-workflow' ),
			'rejected' => __( 'Rejected', 'ecfi-cf-workflow' ),
		);

		$views = array();

		foreach ( $labels as $key => $label ) {
			$count = ECFI_CFW_Pending_Changes::count_all( $key );
			$url   = 'pending' === $key ? $base : add_query_arg( 'status', $key, $base );
			$class = $current === $key ? ' class="current"' : '';

			$views[ $key ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( $url ),
				$class,
				esc_html( $label ),
				esc_html( number_format_i18n( $count ) )
			);
		}

		return $views;
	}

	/**
	 * @inheritdoc
	 */
	public function prepare_items(): void {
		$per_page = 20;
		$orderby  = in_array( $_REQUEST['orderby'] ?? '', ECFI_CFW_Pending_Changes::ALLOWED_ORDERBY, true )
			? sanitize_key( $_REQUEST['orderby'] )
			: 'submitted_at';
		$order    = strtoupper( $_REQUEST['order'] ?? 'DESC' ) === 'ASC' ? 'ASC' : 'DESC';
		$paged    = $this->get_pagenum();
		$status   = $this->get_current_status();

		$total = ECFI_CFW_Pending_Changes::count_all( $status );

		$this->items = ECFI_CFW_Pending_Changes::get_for_review(
			array(
				'orderby'  => $orderby,
				'order'    => $order,
				'per_page' => $per_page,
				'paged'    => $paged,
				'status'   => $status,
			)
		);

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);

		$this->_column_headers = array(
			$this->get_columns(),
			array(),
			$this->get_sortable_columns(),
			$this->get_default_primary_column_name(),
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param object $item Row data.
	 * @return string
	 */
	public function column_cb( $item ): string {
		if ( 'pending' !== $item->status ) {
			return '';
		}

		return sprintf(
			'<input type="checkbox" name="change_ids[]" value="%d" />',
			absint( $item->id )
		);
	}

	/**
	 * Foundation column with row actions.
	 *
	 * @param object $item Row data.
	 * @return string
	 */
	public function column_foundation_title( $item ): string {
		$title = $item->foundation_title ?: __( '(missing foundation)', 'ecfi-cf-workflow' );
		$url   = get_edit_post_link( (int) $item->foundation_id, '' );

		$title_html = $url
			? sprintf( '<strong><a href="%s">%s</a></strong>', esc_url( $url ), esc_html( $title ) )
			: '<strong>' . esc_html( $title ) . '</strong>';

		if ( 'pending' !== $item->status ) {
			return $title_html;
		}

		$actions = array(
			'ecfi-approve' => $this->row_action_link(
				(int) $item->id,
				'approve',
				__( 'Approve', 'ecfi-cf-workflow' ),
				__( 'Approve this change and update the foundation?', 'ecfi-cf-workflow' )
			),
			'ecfi-reject'  => $this->row_action_link(
				(int) $item->id,
				'reject',
				__( 'Reject', 'ecfi-cf-workflow' ),
				__( 'Reject this proposed change?', 'ecfi-cf-workflow' )
			),
		);

		return $title_html . $this->row_actions( $actions );
	}

	/**
	 * Field column.
	 *
	 * @param object $item Row data.
	 * @return string
	 */
	public function column_field_name( $item ): string {
		return esc_html( $this->get_field_label( $item->field_name ) );
	}

	/**
	 * Current value column.
	 *
	 * @param object $item Row data.
	 * @return string
	 */
	public function column_old_value( $item ): string {
		return $this->format_value( (string) $item->old_value, $item );
	}

	/**
	 * Proposed value column.
	 *
	 * @param object $item Row data.
	 * @return string
	 */
	public function column_new_value( $item ): string {
		return $this->format_value( (string) $item->new_value, $item );
	}

	/**
	 * Collaborator column.
	 *
	 * @param object $item Row data.
	 * @return string
	 */
	public function column_collaborator_name( $item ): string {
		$name  = $item->collaborator_name ?: __( '(missing collaborator)', 'ecfi-cf-workflow' );
		$email = $item->collaborator_email ? '<br><span class="ecfi-cfw-muted">' . esc_html( $item->collaborator_email ) . '</span>' : '';

		return esc_html( $name ) . $email;
	}

	/**
	 * Submitted date column.
	 *
	 * @param object $item Row data.
	 * @return string
	 */
	public function column_submitted_at( $item ): string {
		if ( empty( $item->submitted_at ) ) {
			return '&mdash;';
		}

		return esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $item->submitted_at ) ) );
	}

	/**
	 * Status column.
	 *
	 * @param object $item Row data.
	 * @return string
	 */
	public function column_status( $item ): string {
		$status = esc_attr( $item->status );
		$label  = ucfirst( $item->status );

		return sprintf(
			'<span class="ecfi-cfw-badge ecfi-cfw-badge--%s">%s</span>',
			$status,
			esc_html( $label )
		);
	}

	/**
	 * Fallback for columns without a dedicated method.
	 *
	 * @param object $item        Row data.
	 * @param string $column_name Column key.
	 * @return string
	 */
	public function column_default( $item, $column_name ): string {
		$value = $item->$column_name ?? '';
		return '' !== $value ? esc_html( $value ) : '&mdash;';
	}

	/**
	 * @inheritdoc
	 */
	public function no_items(): void {
		esc_html_e( 'No changes found.', 'ecfi-cf-workflow' );
	}

	/**
	 * Returns current status filter.
	 *
	 * @return string
	 */
	private function get_current_status(): string {
		return in_array( $_REQUEST['status'] ?? '', array( 'approved', 'rejected' ), true )
			? sanitize_key( $_REQUEST['status'] )
			: 'pending';
	}

	/**
	 * Renders a GET link for a single-row approve/reject action.
	 * Using a link avoids nested-form issues (the list table is already inside a POST form for bulk actions).
	 *
	 * @param int    $change_id Pending change ID.
	 * @param string $action    'approve' or 'reject'.
	 * @param string $label     Visible link label.
	 * @param string $confirm   Confirmation text shown by JS.
	 * @return string
	 */
	private function row_action_link( int $change_id, string $action, string $label, string $confirm ): string {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'page'      => 'ecfi-cfw-review',
					'action'    => $action,
					'change_id' => $change_id,
					'status'    => $this->get_current_status(),
				),
				admin_url( 'admin.php' )
			),
			"ecfi_cfw_{$action}_change_{$change_id}"
		);

		return sprintf(
			'<a href="%s" data-confirm="%s">%s</a>',
			esc_url( $url ),
			esc_attr( $confirm ),
			esc_html( $label )
		);
	}

	/**
	 * Converts known field keys into readable labels.
	 *
	 * @param string $field_name Field key.
	 * @return string
	 */
	private function get_field_label( string $field_name ): string {
		$labels = array(
			'cf_official_name'    => __( 'Official Name', 'ecfi-cf-workflow' ),
			'cf_name_in_english'  => __( 'Name in English', 'ecfi-cf-workflow' ),
			'year_of_foundation'  => __( 'Year of Foundation', 'ecfi-cf-workflow' ),
			'organisation-type'   => __( 'Organisation Type', 'ecfi-cf-workflow' ),
			'organisation-status' => __( 'Organisation Status', 'ecfi-cf-workflow' ),
			'cf_street_address'   => __( 'Street Address', 'ecfi-cf-workflow' ),
			'cf_address_extra'    => __( 'Address (Extra)', 'ecfi-cf-workflow' ),
			'cf_postal_code'      => __( 'Postal Code', 'ecfi-cf-workflow' ),
			'cf_city'             => __( 'City', 'ecfi-cf-workflow' ),
			'contact_email'       => __( 'Contact Email', 'ecfi-cf-workflow' ),
			'cf_website'          => __( 'Website', 'ecfi-cf-workflow' ),
			'cf_facebook'         => __( 'Facebook', 'ecfi-cf-workflow' ),
			'cf_linkedin'         => __( 'LinkedIn', 'ecfi-cf-workflow' ),
			'cf_x'                => __( 'X (Twitter)', 'ecfi-cf-workflow' ),
			'cf_youtube'          => __( 'YouTube', 'ecfi-cf-workflow' ),
			'cf_instagram'        => __( 'Instagram', 'ecfi-cf-workflow' ),
			'vk'                  => __( 'VK', 'ecfi-cf-workflow' ),
		);

		return $labels[ $field_name ] ?? $field_name;
	}

	/**
	 * Formats a stored value for compact table display, resolving taxonomy slugs to names.
	 *
	 * @param string $value Raw stored value.
	 * @param object $item  Row data (used to read field_type and field_name).
	 * @return string
	 */
	private function format_value( string $value, object $item ): string {
		if ( 'taxonomy' === ( $item->field_type ?? '' ) ) {
			$value = ECFI_CFW_Pending_Changes::get_term_display_name( $value, $item->field_name );
		}

		if ( '' === $value ) {
			return '<em>' . esc_html__( 'Empty', 'ecfi-cf-workflow' ) . '</em>';
		}

		return '<span class="ecfi-cfw-change-value">' . esc_html( $value ) . '</span>';
	}
}
