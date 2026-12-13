<?php
/**
 * Uninstall OPT Student AI.
 *
 * Runs only when WordPress uninstalls the plugin. Dropping these tables
 * permanently deletes every user's OPT profile, jobs, reports, and
 * checklist. Deactivating the plugin does not run this file and keeps
 * all data.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$opt_sa_table_names = array(
	$wpdb->prefix . 'opt_sa_profiles',
	$wpdb->prefix . 'opt_sa_jobs',
	$wpdb->prefix . 'opt_sa_reports',
	$wpdb->prefix . 'opt_sa_checklist',
);

foreach ( $opt_sa_table_names as $opt_sa_table_name ) {
	// Table names are built only from $wpdb->prefix and fixed strings.
	$wpdb->query( "DROP TABLE IF EXISTS {$opt_sa_table_name}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
}
