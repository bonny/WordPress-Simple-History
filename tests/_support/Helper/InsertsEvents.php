<?php

namespace Helper;

use Simple_History\Simple_History;

/**
 * Write events straight to the events and contexts tables.
 *
 * Going through a logger adds context of its own (user, IP address, roles) and
 * uses the current time. Tests of the queries need to know exactly what is in
 * the tables, so they insert the rows themselves.
 *
 * Tests of context keys that a logger writes should still log through that
 * logger, or a key that is wrong in the query is wrong in the test too.
 */
trait InsertsEvents {
	/**
	 * Empty both tables.
	 *
	 * DELETE and not TRUNCATE, so it stays inside the test's transaction.
	 */
	protected function delete_all_events() {
		global $wpdb;

		$simple_history = Simple_History::get_instance();

		$wpdb->query( "DELETE FROM {$simple_history->get_events_table_name()}" );
		$wpdb->query( "DELETE FROM {$simple_history->get_contexts_table_name()}" );
	}

	/**
	 * Insert one event.
	 *
	 * @param string               $logger  Logger slug.
	 * @param string               $key     Message key, or empty string for none.
	 * @param int                  $time    Unix timestamp of the event.
	 * @param array<string,string> $context Context rows.
	 * @param array<string,string> $columns Columns to override in the events table.
	 * @return int Event id.
	 */
	protected function insert_event( $logger, $key, $time, $context = [], $columns = [] ) {
		global $wpdb;

		$simple_history = Simple_History::get_instance();

		$wpdb->insert(
			$simple_history->get_events_table_name(),
			array_merge(
				[
					'logger'      => $logger,
					'level'       => 'info',
					'date'        => gmdate( 'Y-m-d H:i:s', $time ),
					'message'     => 'Test event',
					'initiator'   => 'wp_user',
					'occasionsID' => md5( uniqid( '', true ) ),
				],
				$columns
			)
		);

		$event_id = (int) $wpdb->insert_id;

		if ( $key !== '' ) {
			$context['_message_key'] = $key;
		}

		foreach ( $context as $context_key => $context_value ) {
			$wpdb->insert(
				$simple_history->get_contexts_table_name(),
				[
					'history_id' => $event_id,
					'key'        => $context_key,
					'value'      => $context_value,
				]
			);
		}

		return $event_id;
	}
}
