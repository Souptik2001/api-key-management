<?php
/**
 * API Key Manager.
 *
 * @package all-key-management
 */

namespace Souptik\APIKeyManagement;

use WP_Error;
use WP_Query;

/**
 * API_Key_Manager class.
 */
class API_Key_Manager {

	/**
	 * Current instance.
	 *
	 * @var ?self
	 */
	private static $instance = null;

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
		add_action( 'init', function() {
			
			$debug_mode = defined( 'WP_DEBUG' ) && WP_DEBUG;

			register_post_type( 'akm_api_key', [
				'label'               => 'API Keys',
				'public'              => $debug_mode,
				'show_ui'             => $debug_mode,
				'show_in_menu'        => $debug_mode,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'query_var'           => false,
				'rewrite'             => false,
				'capability_type'     => 'post',
				'supports'            => [ 'title', 'custom-fields' ],
			] );
		} );
	}

	/**
	 * Generate an API key.
	 *
	 * @param int $user_id The user ID for whom the API key is being generated.
	 *
	 * @return string|false The generated API key or false on failure.
	 */
	public static function generate_api_key( $user_id, $data ) {
		if ( empty( $user_id ) || ! is_int( $user_id ) ) {
			return false;
		}

		// Generate the api key.
		$api_key = bin2hex( random_bytes( 16 ) );

		// Create the hashed version of the api key to store in DB.
		$hashed_api_key = wp_hash( $api_key );

		// From the total API key keep first three characters and turn rest into asterisks for display.
		$data['name'] = substr( $api_key, 0, 3 ) . str_repeat( '*', strlen( $api_key ) - 3 );
		$data['user_id'] = absint( $user_id );
		$data['usage_limit'] = isset( $data['usage_limit'] ) && is_numeric( $data['usage_limit'] ) ? absint( $data['usage_limit'] ) : apply_filters( 'api_key_management_default_usage_limit', 1000 );
		$data['usage_count'] = 0;

		// Store the hashed api key in DB.
		$id = wp_insert_post(
			[
				'post_type'   => 'akm_api_key',
				'post_status' => 'publish',
				'post_title'  => $hashed_api_key,
				'meta_input'  => $data,
			]
		);

		if ( $id instanceof WP_Error || empty( $id ) ) {
			return false;
		}

		$extra_meta = apply_filters(
			'api_key_management_extra_api_key_meta',
			[],
			$user_id,
			$id
		);

		// Add extra meta if any.
		if ( ! empty( $extra_meta ) && is_array( $extra_meta ) ) {
			foreach ( $extra_meta as $meta_key => $meta_value ) {
				update_post_meta( $id, $meta_key, $meta_value );
			}
		}

		// Return the api key.
		return $api_key;
	}

	/**
	 * Revoke an API key.
	 *
	 * @param int $id The ID of the API key to revoke.
	 *
	 * @return void
	 */
	public static function revoke_api_key( $id ) {
		// Revoke the api key.
		wp_delete_post( $id, true );
	}

	/**
	 * Get API key usage information.
	 *
	 * @param string $api_key The API key to check.
	 *
	 * @return array|false Array with usage_count, usage_limit, available_usage or false if api key not found.
	 */
	public static function get_api_key_usage_info( $api_key ) {
		// Get the hashed version of the api key to check in DB.
		$hashed_api_key = wp_hash( $api_key );

		// Query the api key post type.
		$query = new WP_Query(
			[
				'post_type'  => 'akm_api_key',
				'post_status'=> 'publish',
				'title'      => $hashed_api_key,
			]
		);

		if ( ! $query->have_posts() ) {
			return false;
		}

		// Get the usage count.
		$usage_count = get_post_meta( $query->posts[0]->ID, 'usage_count', true );
		$usage_count = is_numeric( $usage_count ) ? absint( $usage_count ) : 0;
		$usage_limit = get_post_meta( $query->posts[0]->ID, 'usage_limit', true );
		$usage_limit = is_numeric( $usage_limit ) ? absint( $usage_limit ) : 0;
		$available_usage = $usage_limit > 0 ? max( 0, $usage_limit - $usage_count ) : PHP_INT_MAX;

		return [
			'usage_count' => $usage_count,
			'usage_limit'   => $usage_limit,
			'available_usage' => $available_usage,
		];
	}

	/**
	 * Check if an API key is valid.
	 *
	 * @param string $api_key The API key to check.
	 *
	 * @return bool True if the API key is valid, false otherwise.
	 */
	public static function is_api_key_valid( $api_key ) {
		// Get the hashed version of the api key to check in DB.
		$hashed_api_key = wp_hash( $api_key );

		// Query the api key post type.
		$query = new WP_Query(
			[
				'post_type'  => 'akm_api_key',
				'post_status'=> 'publish',
				'title'      => $hashed_api_key,
			]
		);

		if ( ! $query->have_posts() ) {
			return false;
		}

		$usage_info = self::get_api_key_usage_info( $api_key );

		$is_valid = true;

		// If usage is over then return false.
		if ( false === $usage_info || $usage_info['available_usage'] <= 0 ) {
			$is_valid = false;
		}

		// Using this filter do any other custom validation if needed.
		return apply_filters( 'api_key_management_is_api_key_valid', $is_valid, $api_key, $query->posts[0], get_post_meta($query->posts[0]->ID) );
	}

	/**
	 * Use an API key (increment usage count).
	 *
	 * @param string $api_key The API key to use.
	 *
	 * @return bool True if the API key was used successfully, false otherwise.
	 */
	public function use_api_key( $api_key ) {
		// If usage is over then return false.
		if ( false === self::is_api_key_valid( $api_key ) ) {
			return false;
		}

		// Get the hashed version of the api key to check in DB.
		$hashed_api_key = wp_hash( $api_key );

		// Query the api key post type.
		$query = new WP_Query(
			[
				'post_type'  => 'akm_api_key',
				'post_status'=> 'publish',
				'title'      => $hashed_api_key,
			]
		);

		if ( ! $query->have_posts() ) {
			return false;
		}

		$usage_info = self::get_api_key_usage_info( $api_key );

		// Increment the usage count.
		update_post_meta( $query->posts[0]->ID, 'usage_count', $usage_info['usage_count'] + 1 );

		do_action('api_key_management_api_key_used', $api_key, $query->posts[0], get_post_meta($query->posts[0]->ID) );

		return true;
	}

	/**
	 * Get all API keys of a user.
	 *
	 * @param int $user_id The user ID.
	 *
	 * @return array Array of WP_Post objects representing the API keys.
	 */
	public static function get_api_keys_of_user( $user_id ) {
		if ( empty( $user_id ) || ! is_int( $user_id ) ) {
			return [];
		}

		$meta_query = [
			'relation' => 'AND',
			[
				'key'     => 'user_id',
				'value'   => absint( $user_id ),
			],
		];

		$meta_query = apply_filters( 'api_key_management_user_api_keys_meta_query', $meta_query, $user_id );

		// Query the api key post type.
		$query = new WP_Query(
			[
				'post_type'  => 'akm_api_key',
				'post_status'=> 'publish',
				'numberposts'=> -1,
				'meta_query' => $meta_query,
			]
		);

		if ( ! $query->have_posts() ) {
			return [];
		}

		$api_key_posts = $query->posts;

		$api_keys = [];

		foreach ( $api_key_posts as $post ) {
			$usage_count = get_post_meta( $post->ID, 'usage_count', true );
			$usage_count = is_numeric( $usage_count ) ? absint( $usage_count ) : 0;
			$usage_limit = get_post_meta( $post->ID, 'usage_limit', true );
			$usage_limit = is_numeric( $usage_limit ) ? absint( $usage_limit ) : 0;
			$available_usage = $usage_limit > 0 ? max( 0, $usage_limit - $usage_count ) : PHP_INT_MAX;

			$api_key_data = [
				'name'            => get_post_meta( $post->ID, 'name', true ),
				'id'              => $post->ID,
				'hashed_api_key' => $post->post_title,
				'created_at'     => $post->post_date,
				'usage_count'    => $usage_count,
				'usage_limit'    => $usage_limit,
				'available_usage'=> $available_usage,
			];

			$api_key_data = apply_filters( 'api_key_management_api_key_data', $api_key_data, $post );

			$api_keys[] = $api_key_data;
		}

		return $api_keys;
	}
}
