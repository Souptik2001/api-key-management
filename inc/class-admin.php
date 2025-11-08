<?php
/**
 * Admin side things.
 *
 * @package all-key-management
 */

namespace Souptik\APIKeyManagement;

/**
 * Admin class.
 */
class Admin {

	/**
	 * Current instance.
	 *
	 * @var ?self
	 */
	private static $instance = null;

	/**
	 * Option group name.
	 *
	 * @var string
	 */
	public static string $option_group = 'api_key_management_options';

	/**
	 * Get current instance.
	 *
	 * @return self
	 */
	public static function get_instance(): self {
		// Check if instance is already present.
		if ( ! self::$instance ) {
			// Create the self instance.
			self::$instance = new self();
		}

		// Return the instance.
		return self::$instance;
	}

	/**
	 * Setup hooks and filters.
	 *
	 * @return void
	 */
	public function setup(): void {
		// Setup hooks.
		add_action( 'admin_init', [ $this, 'save_submissions' ] );
		add_action( 'admin_menu', [ $this, 'admin_menu_item' ] );
	}

	public function save_submissions() {
		// Add a new API key.
		if ( isset( $_POST['api_key_management_add'] ) && check_admin_referer( 'api_key_management_add_key' ) ) {
			$max_usage  = absint( $_POST['api_key_max_usage'] ?? 0 );

			if ( $max_usage > 0 ) {
				$generated_api_key = API_Key_Manager::generate_api_key( get_current_user_id(), [ 'usage_limit' => $max_usage ] );
				if ( false !== $generated_api_key ) {
					// Success.
					add_settings_error( self::$option_group, 'key_added', sprintf( 'API key created successfully - %s (this will not be displayed again)', $generated_api_key ), 'updated' );
					return;
				} else {
					add_settings_error( self::$option_group, 'key_add_failed', 'Failed to create new API key.', 'error' );
					return;
				}
			}
		}

		// Revoke an API key.
		if ( isset( $_POST['api_key_management_revoke'] ) && check_admin_referer( 'api_key_management_revoke_key' ) ) {
			$key_id = absint( $_POST['key_id'] ?? 0 );

			API_Key_Manager::revoke_api_key( $key_id );
			add_settings_error( self::$option_group, 'key_revoked', 'API key revoked.', 'updated' );
		}
	}

	/**
	 * Get WordPress capability to perform admin actions.
	 *
	 * @return string
	 */
	public static function get_admin_capability(): string {
		$capability = apply_filters( 'api_key_management_admin_capability', 'manage_options' );
		if ( ! is_string( $capability ) ) {
			$capability = 'manage_options';
		}

		return $capability;
	}

	/**
	 * Add admin menu item.
	 *
	 * @return void
	 */
	public function admin_menu_item(): void {
		add_menu_page(
			__( 'API Key Management', 'api-key-management' ),
			__( 'API Key Management', 'api-key-management' ),
			self::get_admin_capability(),
			self::$option_group,
			[ $this, 'render_options_page' ],
			'dashicons-lock',
			60
		);
	}

	/**
	 * Render options page.
	 *
	 * @return void
	 */
	public static function render_options_page(): void {
		$keys = API_Key_Manager::get_api_keys_of_user( get_current_user_id() );
		settings_errors( self::$option_group );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'API Key Manager', 'api-key-management' ); ?></h1>

			<h2><?php esc_html_e( 'Existing API Keys', 'api-key-management' ); ?></h2>
			<?php if ( empty( $keys ) ) : ?>
				<p><?php esc_html_e( 'No API keys created yet.', 'api-key-management' ); ?></p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:800px;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Key', 'api-key-management' ); ?></th>
							<th>Usage</th>
							<th>Created</th>
							<th>Actions</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $keys as $key ) : ?>
							<tr>
								<td><code><?php echo esc_html( $key['name'] ); ?></code></td>
								<td><?php echo intval( $key['usage_count'] ) . ' / ' . intval( $key['usage_limit'] ); ?></td>
								<td><?php echo esc_html( $key['created_at'] ); ?></td>
								<td>
									<form method="post" style="display:inline;">
										<?php wp_nonce_field( 'api_key_management_revoke_key' ); ?>
										<input type="hidden" name="key_id" value="<?php echo esc_attr( $key['id'] ); ?>">
										<button class="button button-secondary" name="api_key_management_revoke" value="1" onclick="return confirm('Are you sure?');">Revoke</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<hr>

			<h2>Add New API Key</h2>
			<form method="post" style="max-width:400px;">
				<?php wp_nonce_field( 'api_key_management_add_key' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="api_key_max_usage">Max Usage</label></th>
						<td><input type="number" name="api_key_max_usage" id="api_key_max_usage" class="small-text" min="1" required></td>
					</tr>
				</table>
				<p><button class="button button-primary" name="api_key_management_add" value="1">Add</button></p>
			</form>
		</div>
		<?php
	}

}
