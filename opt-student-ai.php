<?php
/**
 * Plugin Name: OPT Student AI
 * Description: A per-user OPT tracker for logged-in students: profile dates, jobs, changes to report, and a document checklist, shown with the [opt_student_ai] shortcode. For tracking and learning only, not legal advice.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: opt-student-ai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OPT_SA_VERSION', '1.0.0' );
define( 'OPT_SA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Table names, always built from the site prefix.
 *
 * @return array Map of short name => full table name.
 */
function opt_sa_tables() {
	global $wpdb;

	return array(
		'profiles'  => $wpdb->prefix . 'opt_sa_profiles',
		'jobs'      => $wpdb->prefix . 'opt_sa_jobs',
		'reports'   => $wpdb->prefix . 'opt_sa_reports',
		'checklist' => $wpdb->prefix . 'opt_sa_checklist',
	);
}

/**
 * Create the plugin tables on activation.
 *
 * No unique key on the checklist table: a user may add several custom
 * items, so uniqueness on (user_id, item_key) would be in the way.
 * Custom items get their own 'custom-...' item_key instead.
 */
function opt_sa_activate() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$tables          = opt_sa_tables();
	$charset_collate = $wpdb->get_charset_collate();

	$profiles  = $tables['profiles'];
	$jobs      = $tables['jobs'];
	$reports   = $tables['reports'];
	$checklist = $tables['checklist'];

	$sql_profiles = "CREATE TABLE {$profiles} (
		user_id bigint(20) unsigned NOT NULL,
		program_end date DEFAULT NULL,
		opt_start date DEFAULT NULL,
		opt_end date DEFAULT NULL,
		opt_type varchar(20) NOT NULL DEFAULT 'initial',
		travel_signature date DEFAULT NULL,
		language varchar(20) NOT NULL DEFAULT 'en',
		updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY  (user_id)
	) {$charset_collate};";

	$sql_jobs = "CREATE TABLE {$jobs} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		user_id bigint(20) unsigned NOT NULL,
		employer varchar(190) NOT NULL DEFAULT '',
		title varchar(190) NOT NULL DEFAULT '',
		start_date date NOT NULL,
		end_date date DEFAULT NULL,
		hours_per_week decimal(5,2) NOT NULL DEFAULT 0.00,
		created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY  (id),
		KEY user_id (user_id)
	) {$charset_collate};";

	$sql_reports = "CREATE TABLE {$reports} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		user_id bigint(20) unsigned NOT NULL,
		change_type varchar(40) NOT NULL DEFAULT 'other',
		change_date date NOT NULL,
		reported_date date DEFAULT NULL,
		notes text NOT NULL,
		created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY  (id),
		KEY user_id (user_id)
	) {$charset_collate};";

	$sql_checklist = "CREATE TABLE {$checklist} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		user_id bigint(20) unsigned NOT NULL,
		item_key varchar(60) NOT NULL DEFAULT '',
		label varchar(190) NOT NULL DEFAULT '',
		done tinyint(1) NOT NULL DEFAULT 0,
		sort_order int(11) NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		KEY user_id (user_id)
	) {$charset_collate};";

	dbDelta( $sql_profiles );
	dbDelta( $sql_jobs );
	dbDelta( $sql_reports );
	dbDelta( $sql_checklist );
}
register_activation_hook( __FILE__, 'opt_sa_activate' );

/**
 * Deactivation deliberately keeps all data.
 * Tables are only dropped by uninstall.php.
 */
function opt_sa_deactivate() {
	// Intentionally empty: deactivating must not delete user data.
}
register_deactivation_hook( __FILE__, 'opt_sa_deactivate' );

/**
 * Whitelists.
 *
 * @return array
 */
function opt_sa_allowed_opt_types() {
	return array( 'initial', 'stem' );
}

/**
 * @return array
 */
function opt_sa_allowed_change_types() {
	return array( 'started_job', 'ended_job', 'address', 'employer', 'other' );
}

/**
 * @return array
 */
function opt_sa_allowed_languages() {
	return array(
		'en',
		'hi',
		'gu',
		'gu-roman',
		'te',
		'ta',
		'mr',
		'bn',
		'pa',
		'ur',
		'ne',
		'zh',
		'es',
		'pt',
		'ko',
		'ja',
		'vi',
		'ar',
		'fr',
	);
}

/**
 * Standard checklist items seeded once per user, in order.
 *
 * @return array
 */
function opt_sa_standard_checklist_keys() {
	return array(
		'passport',
		'visa',
		'i20',
		'ead',
		'ssn',
		'i94',
		'offer_letter',
		'pay_stubs',
		'travel_signature',
		'i983',
	);
}

/**
 * Read one sanitized scalar POST field as text.
 *
 * @param string $key     Field name.
 * @param string $default Value when the field is missing or not scalar.
 * @return string
 */
function opt_sa_post_text( $key, $default = '' ) {
	if ( ! isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is checked in opt_sa_require_user() before any handler reads input.
		return $default;
	}

	$value = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above.

	if ( ! is_scalar( $value ) ) {
		return $default;
	}

	return sanitize_text_field( (string) $value );
}

/**
 * Read one sanitized scalar POST field as multi-line text.
 *
 * @param string $key     Field name.
 * @param string $default Value when the field is missing or not scalar.
 * @return string
 */
function opt_sa_post_textarea( $key, $default = '' ) {
	if ( ! isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is checked in opt_sa_require_user() before any handler reads input.
		return $default;
	}

	$value = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above.

	if ( ! is_scalar( $value ) ) {
		return $default;
	}

	return sanitize_textarea_field( (string) $value );
}

/**
 * Strictly validate a Y-m-d date.
 *
 * @param string $value       Raw value.
 * @param bool   $allow_empty Whether an empty string is acceptable.
 * @return string|false The validated date, '' for an allowed empty value,
 *                      or false when invalid.
 */
function opt_sa_validate_date( $value, $allow_empty ) {
	$value = trim( (string) $value );

	if ( '' === $value ) {
		return $allow_empty ? '' : false;
	}

	if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
		return false;
	}

	$date = DateTime::createFromFormat( '!Y-m-d', $value );

	if ( false === $date || $date->format( 'Y-m-d' ) !== $value ) {
		return false;
	}

	return $value;
}

/**
 * Turn an empty validated date into a database NULL.
 *
 * @param string $value Validated date or ''.
 * @return string|null
 */
function opt_sa_date_or_null( $value ) {
	return '' === $value ? null : $value;
}

/**
 * Send a JSON error and stop.
 *
 * @param string $message Human-readable message.
 * @param int    $status  HTTP status code.
 */
function opt_sa_error( $message, $status = 400 ) {
	wp_send_json_error( array( 'message' => $message ), $status );
}

/**
 * Gate every AJAX handler: valid nonce, logged-in user.
 *
 * Handlers are registered for wp_ajax_ only (never wp_ajax_nopriv_),
 * and the user ID always comes from the session, never from input.
 *
 * @return int Current user ID.
 */
function opt_sa_require_user() {
	check_ajax_referer( 'opt_sa_nonce', 'nonce' );

	if ( ! is_user_logged_in() ) {
		opt_sa_error( __( 'You must be logged in.', 'opt-student-ai' ), 403 );
	}

	$user_id = get_current_user_id();

	if ( $user_id <= 0 ) {
		opt_sa_error( __( 'You must be logged in.', 'opt-student-ai' ), 403 );
	}

	return $user_id;
}

/**
 * Read a positive integer ID from POST, or send an error.
 *
 * @param string $key Field name.
 * @return int
 */
function opt_sa_post_id( $key = 'id' ) {
	$raw = opt_sa_post_text( $key );

	if ( '' === $raw || 1 !== preg_match( '/^\d+$/', $raw ) ) {
		opt_sa_error( __( 'A valid id is required.', 'opt-student-ai' ) );
	}

	$id = (int) $raw;

	if ( $id <= 0 ) {
		opt_sa_error( __( 'A valid id is required.', 'opt-student-ai' ) );
	}

	return $id;
}

/**
 * Seed the 10 standard checklist items the first time a user has none.
 *
 * @param int $user_id Current user ID.
 */
function opt_sa_seed_checklist( $user_id ) {
	global $wpdb;

	$tables = opt_sa_tables();
	$table  = $tables['checklist'];

	$count = $wpdb->get_var(
		$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $user_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix only.
	);

	if ( null === $count || (int) $count > 0 ) {
		return;
	}

	$sort_order = 1;

	foreach ( opt_sa_standard_checklist_keys() as $item_key ) {
		$wpdb->insert(
			$table,
			array(
				'user_id'    => $user_id,
				'item_key'   => $item_key,
				'label'      => '',
				'done'       => 0,
				'sort_order' => $sort_order,
			),
			array( '%d', '%s', '%s', '%d', '%d' )
		);

		$sort_order++;
	}
}

/**
 * Build the full state for one user. Every query is scoped to that user.
 *
 * Dates that are not set come back as empty strings; nothing is
 * prefilled with anyone's personal dates.
 *
 * @param int $user_id Current user ID.
 * @return array
 */
function opt_sa_get_state_data( $user_id ) {
	global $wpdb;

	opt_sa_seed_checklist( $user_id );

	$tables = opt_sa_tables();

	$profile = array(
		'program_end'      => '',
		'opt_start'        => '',
		'opt_end'          => '',
		'opt_type'         => 'initial',
		'travel_signature' => '',
		'language'         => 'en',
	);

	$profiles_table = $tables['profiles'];
	$row            = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT program_end, opt_start, opt_end, opt_type, travel_signature, language FROM {$profiles_table} WHERE user_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix only.
			$user_id
		),
		ARRAY_A
	);

	if ( is_array( $row ) ) {
		$profile['program_end']      = isset( $row['program_end'] ) ? (string) $row['program_end'] : '';
		$profile['opt_start']        = isset( $row['opt_start'] ) ? (string) $row['opt_start'] : '';
		$profile['opt_end']          = isset( $row['opt_end'] ) ? (string) $row['opt_end'] : '';
		$profile['travel_signature'] = isset( $row['travel_signature'] ) ? (string) $row['travel_signature'] : '';

		if ( isset( $row['opt_type'] ) && in_array( $row['opt_type'], opt_sa_allowed_opt_types(), true ) ) {
			$profile['opt_type'] = $row['opt_type'];
		}

		if ( isset( $row['language'] ) && in_array( $row['language'], opt_sa_allowed_languages(), true ) ) {
			$profile['language'] = $row['language'];
		}
	}

	$jobs       = array();
	$jobs_table = $tables['jobs'];
	$job_rows   = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, employer, title, start_date, end_date, hours_per_week FROM {$jobs_table} WHERE user_id = %d ORDER BY start_date ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix only.
			$user_id
		),
		ARRAY_A
	);

	if ( is_array( $job_rows ) ) {
		foreach ( $job_rows as $job ) {
			$jobs[] = array(
				'id'             => (int) $job['id'],
				'employer'       => (string) $job['employer'],
				'title'          => (string) $job['title'],
				'start_date'     => (string) $job['start_date'],
				'end_date'       => isset( $job['end_date'] ) ? (string) $job['end_date'] : '',
				'hours_per_week' => (float) $job['hours_per_week'],
			);
		}
	}

	$reports       = array();
	$reports_table = $tables['reports'];
	$report_rows   = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, change_type, change_date, reported_date, notes FROM {$reports_table} WHERE user_id = %d ORDER BY change_date ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix only.
			$user_id
		),
		ARRAY_A
	);

	if ( is_array( $report_rows ) ) {
		foreach ( $report_rows as $report ) {
			$reports[] = array(
				'id'            => (int) $report['id'],
				'change_type'   => (string) $report['change_type'],
				'change_date'   => (string) $report['change_date'],
				'reported_date' => isset( $report['reported_date'] ) ? (string) $report['reported_date'] : '',
				'notes'         => (string) $report['notes'],
			);
		}
	}

	$checklist       = array();
	$checklist_table = $tables['checklist'];
	$checklist_rows  = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, item_key, label, done, sort_order FROM {$checklist_table} WHERE user_id = %d ORDER BY sort_order ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix only.
			$user_id
		),
		ARRAY_A
	);

	if ( is_array( $checklist_rows ) ) {
		foreach ( $checklist_rows as $item ) {
			$checklist[] = array(
				'id'         => (int) $item['id'],
				'item_key'   => (string) $item['item_key'],
				'label'      => (string) $item['label'],
				'done'       => (int) $item['done'] ? 1 : 0,
				'sort_order' => (int) $item['sort_order'],
			);
		}
	}

	return array(
		'profile'   => $profile,
		'jobs'      => $jobs,
		'reports'   => $reports,
		'checklist' => $checklist,
	);
}

/**
 * Send the fresh full state as a JSON success response.
 *
 * @param int $user_id Current user ID.
 */
function opt_sa_send_state( $user_id ) {
	wp_send_json_success( opt_sa_get_state_data( $user_id ) );
}

/**
 * Whether a profile row already exists for this user.
 *
 * @param int $user_id Current user ID.
 * @return bool
 */
function opt_sa_profile_exists( $user_id ) {
	global $wpdb;

	$tables = opt_sa_tables();
	$table  = $tables['profiles'];

	$found = $wpdb->get_var(
		$wpdb->prepare( "SELECT user_id FROM {$table} WHERE user_id = %d", $user_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix only.
	);

	return null !== $found;
}

/**
 * AJAX: return the current user's full state.
 */
function opt_sa_ajax_get_state() {
	$user_id = opt_sa_require_user();
	opt_sa_send_state( $user_id );
}
add_action( 'wp_ajax_opt_sa_get_state', 'opt_sa_ajax_get_state' );

/**
 * AJAX: create or update the current user's profile, then return state.
 */
function opt_sa_ajax_save_profile() {
	global $wpdb;

	$user_id = opt_sa_require_user();

	$program_end      = opt_sa_validate_date( opt_sa_post_text( 'program_end' ), true );
	$opt_start        = opt_sa_validate_date( opt_sa_post_text( 'opt_start' ), true );
	$opt_end          = opt_sa_validate_date( opt_sa_post_text( 'opt_end' ), true );
	$travel_signature = opt_sa_validate_date( opt_sa_post_text( 'travel_signature' ), true );

	if ( false === $program_end || false === $opt_start || false === $opt_end || false === $travel_signature ) {
		opt_sa_error( __( 'Dates must be valid and in YYYY-MM-DD format.', 'opt-student-ai' ) );
	}

	$opt_type = opt_sa_post_text( 'opt_type', 'initial' );

	if ( '' === $opt_type ) {
		$opt_type = 'initial';
	}

	if ( ! in_array( $opt_type, opt_sa_allowed_opt_types(), true ) ) {
		opt_sa_error( __( 'Invalid OPT type.', 'opt-student-ai' ) );
	}

	$language = opt_sa_post_text( 'language' );

	if ( '' === $language ) {
		// The language has its own action, so a profile save that does
		// not send one keeps the saved choice instead of resetting it.
		$tables         = opt_sa_tables();
		$profiles_table = $tables['profiles'];
		$saved_language = $wpdb->get_var(
			$wpdb->prepare( "SELECT language FROM {$profiles_table} WHERE user_id = %d", $user_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix only.
		);
		$language       = in_array( $saved_language, opt_sa_allowed_languages(), true ) ? $saved_language : 'en';
	}

	if ( ! in_array( $language, opt_sa_allowed_languages(), true ) ) {
		opt_sa_error( __( 'Invalid language.', 'opt-student-ai' ) );
	}

	$tables = opt_sa_tables();
	$table  = $tables['profiles'];

	$data = array(
		'program_end'      => opt_sa_date_or_null( $program_end ),
		'opt_start'        => opt_sa_date_or_null( $opt_start ),
		'opt_end'          => opt_sa_date_or_null( $opt_end ),
		'opt_type'         => $opt_type,
		'travel_signature' => opt_sa_date_or_null( $travel_signature ),
		'language'         => $language,
		'updated_at'       => current_time( 'mysql' ),
	);

	$formats = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' );

	if ( opt_sa_profile_exists( $user_id ) ) {
		$result = $wpdb->update(
			$table,
			$data,
			array( 'user_id' => $user_id ),
			$formats,
			array( '%d' )
		);
	} else {
		$data    = array_merge( array( 'user_id' => $user_id ), $data );
		$formats = array_merge( array( '%d' ), $formats );
		$result  = $wpdb->insert( $table, $data, $formats );
	}

	if ( false === $result ) {
		opt_sa_error( __( 'Could not save your profile.', 'opt-student-ai' ), 500 );
	}

	opt_sa_send_state( $user_id );
}
add_action( 'wp_ajax_opt_sa_save_profile', 'opt_sa_ajax_save_profile' );

/**
 * AJAX: save only the language preference.
 */
function opt_sa_ajax_save_language() {
	global $wpdb;

	$user_id  = opt_sa_require_user();
	$language = opt_sa_post_text( 'language' );

	if ( ! in_array( $language, opt_sa_allowed_languages(), true ) ) {
		opt_sa_error( __( 'Invalid language.', 'opt-student-ai' ) );
	}

	$tables = opt_sa_tables();
	$table  = $tables['profiles'];

	if ( opt_sa_profile_exists( $user_id ) ) {
		$result = $wpdb->update(
			$table,
			array(
				'language'   => $language,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'user_id' => $user_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	} else {
		$result = $wpdb->insert(
			$table,
			array(
				'user_id'    => $user_id,
				'language'   => $language,
				'updated_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s' )
		);
	}

	if ( false === $result ) {
		opt_sa_error( __( 'Could not save your language.', 'opt-student-ai' ), 500 );
	}

	wp_send_json_success(
		array(
			'ok'       => true,
			'language' => $language,
		)
	);
}
add_action( 'wp_ajax_opt_sa_save_language', 'opt_sa_ajax_save_language' );

/**
 * AJAX: add a job for the current user, then return state.
 */
function opt_sa_ajax_add_job() {
	global $wpdb;

	$user_id = opt_sa_require_user();

	$employer = opt_sa_post_text( 'employer' );
	$title    = opt_sa_post_text( 'title' );

	if ( '' === $employer ) {
		opt_sa_error( __( 'Employer is required.', 'opt-student-ai' ) );
	}

	$start_date = opt_sa_validate_date( opt_sa_post_text( 'start_date' ), false );
	$end_date   = opt_sa_validate_date( opt_sa_post_text( 'end_date' ), true );

	if ( false === $start_date || false === $end_date ) {
		opt_sa_error( __( 'Dates must be valid and in YYYY-MM-DD format.', 'opt-student-ai' ) );
	}

	if ( '' !== $end_date && $end_date < $start_date ) {
		opt_sa_error( __( 'The end date cannot be before the start date.', 'opt-student-ai' ) );
	}

	$hours_raw = opt_sa_post_text( 'hours_per_week' );

	if ( '' === $hours_raw ) {
		$hours = 0.0;
	} elseif ( is_numeric( $hours_raw ) ) {
		$hours = (float) $hours_raw;
	} else {
		opt_sa_error( __( 'Hours per week must be a number between 0 and 168.', 'opt-student-ai' ) );
		$hours = 0.0;
	}

	if ( $hours < 0 || $hours > 168 ) {
		opt_sa_error( __( 'Hours per week must be a number between 0 and 168.', 'opt-student-ai' ) );
	}

	$tables = opt_sa_tables();

	$result = $wpdb->insert(
		$tables['jobs'],
		array(
			'user_id'        => $user_id,
			'employer'       => $employer,
			'title'          => $title,
			'start_date'     => $start_date,
			'end_date'       => opt_sa_date_or_null( $end_date ),
			'hours_per_week' => $hours,
			'created_at'     => current_time( 'mysql' ),
		),
		array( '%d', '%s', '%s', '%s', '%s', '%f', '%s' )
	);

	if ( false === $result ) {
		opt_sa_error( __( 'Could not add the job.', 'opt-student-ai' ), 500 );
	}

	opt_sa_send_state( $user_id );
}
add_action( 'wp_ajax_opt_sa_add_job', 'opt_sa_ajax_add_job' );

/**
 * Delete one row owned by the current user, or send an error.
 *
 * @param string $table   Full table name from opt_sa_tables().
 * @param int    $id      Row ID.
 * @param int    $user_id Current user ID.
 */
function opt_sa_delete_owned_row( $table, $id, $user_id ) {
	global $wpdb;

	$result = $wpdb->delete(
		$table,
		array(
			'id'      => $id,
			'user_id' => $user_id,
		),
		array( '%d', '%d' )
	);

	if ( false === $result ) {
		opt_sa_error( __( 'Could not delete that item.', 'opt-student-ai' ), 500 );
	}

	if ( 0 === (int) $result ) {
		opt_sa_error( __( 'That item was not found.', 'opt-student-ai' ), 404 );
	}
}

/**
 * AJAX: delete one of the current user's jobs, then return state.
 */
function opt_sa_ajax_delete_job() {
	$user_id = opt_sa_require_user();
	$id      = opt_sa_post_id( 'id' );
	$tables  = opt_sa_tables();

	opt_sa_delete_owned_row( $tables['jobs'], $id, $user_id );
	opt_sa_send_state( $user_id );
}
add_action( 'wp_ajax_opt_sa_delete_job', 'opt_sa_ajax_delete_job' );

/**
 * AJAX: add a change to report, then return state.
 */
function opt_sa_ajax_add_report() {
	global $wpdb;

	$user_id     = opt_sa_require_user();
	$change_type = opt_sa_post_text( 'change_type' );

	if ( ! in_array( $change_type, opt_sa_allowed_change_types(), true ) ) {
		opt_sa_error( __( 'Invalid change type.', 'opt-student-ai' ) );
	}

	$change_date   = opt_sa_validate_date( opt_sa_post_text( 'change_date' ), false );
	$reported_date = opt_sa_validate_date( opt_sa_post_text( 'reported_date' ), true );

	if ( false === $change_date || false === $reported_date ) {
		opt_sa_error( __( 'Dates must be valid and in YYYY-MM-DD format.', 'opt-student-ai' ) );
	}

	$notes  = opt_sa_post_textarea( 'notes' );
	$tables = opt_sa_tables();

	$result = $wpdb->insert(
		$tables['reports'],
		array(
			'user_id'       => $user_id,
			'change_type'   => $change_type,
			'change_date'   => $change_date,
			'reported_date' => opt_sa_date_or_null( $reported_date ),
			'notes'         => $notes,
			'created_at'    => current_time( 'mysql' ),
		),
		array( '%d', '%s', '%s', '%s', '%s', '%s' )
	);

	if ( false === $result ) {
		opt_sa_error( __( 'Could not add the report.', 'opt-student-ai' ), 500 );
	}

	opt_sa_send_state( $user_id );
}
add_action( 'wp_ajax_opt_sa_add_report', 'opt_sa_ajax_add_report' );

/**
 * AJAX: mark one of the current user's reports as reported.
 *
 * reported_date is optional and defaults to today on the site.
 */
function opt_sa_ajax_mark_reported() {
	global $wpdb;

	$user_id = opt_sa_require_user();
	$id      = opt_sa_post_id( 'id' );

	$reported_raw = opt_sa_post_text( 'reported_date' );

	if ( '' === $reported_raw ) {
		$reported_date = current_time( 'Y-m-d' );
	} else {
		$reported_date = opt_sa_validate_date( $reported_raw, false );
	}

	if ( false === $reported_date ) {
		opt_sa_error( __( 'Dates must be valid and in YYYY-MM-DD format.', 'opt-student-ai' ) );
	}

	$tables = opt_sa_tables();
	$table  = $tables['reports'];

	$owned = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$table} WHERE id = %d AND user_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix only.
			$id,
			$user_id
		)
	);

	if ( null === $owned ) {
		opt_sa_error( __( 'That report was not found.', 'opt-student-ai' ), 404 );
	}

	$result = $wpdb->update(
		$table,
		array( 'reported_date' => $reported_date ),
		array(
			'id'      => $id,
			'user_id' => $user_id,
		),
		array( '%s' ),
		array( '%d', '%d' )
	);

	if ( false === $result ) {
		opt_sa_error( __( 'Could not update the report.', 'opt-student-ai' ), 500 );
	}

	opt_sa_send_state( $user_id );
}
add_action( 'wp_ajax_opt_sa_mark_reported', 'opt_sa_ajax_mark_reported' );

/**
 * AJAX: delete one of the current user's reports, then return state.
 */
function opt_sa_ajax_delete_report() {
	$user_id = opt_sa_require_user();
	$id      = opt_sa_post_id( 'id' );
	$tables  = opt_sa_tables();

	opt_sa_delete_owned_row( $tables['reports'], $id, $user_id );
	opt_sa_send_state( $user_id );
}
add_action( 'wp_ajax_opt_sa_delete_report', 'opt_sa_ajax_delete_report' );

/**
 * AJAX: set a checklist item done or not done, then return state.
 */
function opt_sa_ajax_toggle_checklist() {
	global $wpdb;

	$user_id = opt_sa_require_user();
	$id      = opt_sa_post_id( 'id' );
	$raw     = strtolower( opt_sa_post_text( 'done' ) );

	if ( in_array( $raw, array( '1', 'true', 'yes', 'on' ), true ) ) {
		$done = 1;
	} elseif ( in_array( $raw, array( '0', 'false', 'no', 'off', '' ), true ) ) {
		$done = 0;
	} else {
		opt_sa_error( __( 'Done must be 0 or 1.', 'opt-student-ai' ) );
		$done = 0;
	}

	$tables = opt_sa_tables();
	$table  = $tables['checklist'];

	$owned = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$table} WHERE id = %d AND user_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix only.
			$id,
			$user_id
		)
	);

	if ( null === $owned ) {
		opt_sa_error( __( 'That checklist item was not found.', 'opt-student-ai' ), 404 );
	}

	$result = $wpdb->update(
		$table,
		array( 'done' => $done ),
		array(
			'id'      => $id,
			'user_id' => $user_id,
		),
		array( '%d' ),
		array( '%d', '%d' )
	);

	if ( false === $result ) {
		opt_sa_error( __( 'Could not update the checklist item.', 'opt-student-ai' ), 500 );
	}

	opt_sa_send_state( $user_id );
}
add_action( 'wp_ajax_opt_sa_toggle_checklist', 'opt_sa_ajax_toggle_checklist' );

/**
 * AJAX: add a custom checklist item, then return state.
 */
function opt_sa_ajax_add_checklist() {
	global $wpdb;

	$user_id = opt_sa_require_user();
	$label   = opt_sa_post_text( 'label' );

	if ( '' === $label ) {
		opt_sa_error( __( 'A label is required.', 'opt-student-ai' ) );
	}

	opt_sa_seed_checklist( $user_id );

	$tables = opt_sa_tables();
	$table  = $tables['checklist'];

	$max_sort = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT MAX(sort_order) FROM {$table} WHERE user_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name comes from $wpdb->prefix only.
			$user_id
		)
	);

	$sort_order = null === $max_sort ? 1 : (int) $max_sort + 1;
	$item_key   = 'custom-' . substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 32 );

	$result = $wpdb->insert(
		$table,
		array(
			'user_id'    => $user_id,
			'item_key'   => $item_key,
			'label'      => $label,
			'done'       => 0,
			'sort_order' => $sort_order,
		),
		array( '%d', '%s', '%s', '%d', '%d' )
	);

	if ( false === $result ) {
		opt_sa_error( __( 'Could not add the checklist item.', 'opt-student-ai' ), 500 );
	}

	opt_sa_send_state( $user_id );
}
add_action( 'wp_ajax_opt_sa_add_checklist', 'opt_sa_ajax_add_checklist' );

/**
 * AJAX: delete one of the current user's checklist items, then return state.
 */
function opt_sa_ajax_delete_checklist() {
	$user_id = opt_sa_require_user();
	$id      = opt_sa_post_id( 'id' );
	$tables  = opt_sa_tables();

	opt_sa_delete_owned_row( $tables['checklist'], $id, $user_id );
	opt_sa_send_state( $user_id );
}
add_action( 'wp_ajax_opt_sa_delete_checklist', 'opt_sa_ajax_delete_checklist' );

/**
 * Shortcode: [opt_student_ai]
 *
 * Logged-out visitors only get a login link. Logged-in users get the
 * app container plus the stylesheet and the scripts in dependency
 * order: logic, i18n, faq, app.
 *
 * @return string
 */
function opt_sa_shortcode() {
	if ( ! is_user_logged_in() ) {
		$login_url = wp_login_url( get_permalink() );

		return '<div class="opt-sa opt-sa-login-required"><p>'
			. esc_html__( 'You must be logged in to use the OPT tracker, so your dates stay private to your account.', 'opt-student-ai' )
			. ' <a href="' . esc_url( $login_url ) . '">'
			. esc_html__( 'Log in', 'opt-student-ai' )
			. '</a></p></div>';
	}

	wp_enqueue_style(
		'opt-sa-style',
		OPT_SA_PLUGIN_URL . 'assets/css/opt-student-ai.css',
		array(),
		OPT_SA_VERSION
	);

	wp_enqueue_script(
		'opt-sa-logic',
		OPT_SA_PLUGIN_URL . 'assets/js/logic.js',
		array(),
		OPT_SA_VERSION,
		true
	);

	wp_enqueue_script(
		'opt-sa-i18n',
		OPT_SA_PLUGIN_URL . 'assets/js/i18n.js',
		array( 'opt-sa-logic' ),
		OPT_SA_VERSION,
		true
	);

	wp_enqueue_script(
		'opt-sa-faq',
		OPT_SA_PLUGIN_URL . 'assets/js/faq.js',
		array( 'opt-sa-i18n' ),
		OPT_SA_VERSION,
		true
	);

	wp_enqueue_script(
		'opt-sa-app',
		OPT_SA_PLUGIN_URL . 'assets/js/app.js',
		array( 'opt-sa-faq' ),
		OPT_SA_VERSION,
		true
	);

	wp_localize_script(
		'opt-sa-app',
		'OptSAConfig',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'opt_sa_nonce' ),
		)
	);

	return '<div id="opt-sa-app" class="opt-sa"></div>'
		. '<noscript><p>'
		. esc_html__( 'The OPT tracker needs JavaScript turned on in your browser.', 'opt-student-ai' )
		. '</p></noscript>';
}
add_shortcode( 'opt_student_ai', 'opt_sa_shortcode' );
