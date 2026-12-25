<?php
/**
 * Reads and writes of the two tables, the cap and the counts (SPEC §9, F1, F5).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

/**
 * Every write and delete on the items and problems tables.
 *
 * Each write returns false on a database error; the caller reads $wpdb->last_error.
 * When the tables are missing (no schema version), writes do nothing and return true (SPEC §11).
 */
final class Items {

	const DEFAULT_CAP = 50000;

	/**
	 * Whether the tables are known to exist and the network's data was not removed. Autoloaded options, at most one query a request.
	 */
	public static function ready(): bool {
		return ! Lifecycle::cleaned() && false !== get_option( Lifecycle::VERSION_OPT, false );
	}

	/**
	 * Run a write without printing errors.
	 *
	 * @param string $sql Prepared statement.
	 */
	private static function run( string $sql ): bool {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$result     = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Prepared by the caller, our own tables.
		$wpdb->suppress_errors( $suppressed );
		return false !== $result;
	}

	/**
	 * A comma list of integers for an IN clause.
	 *
	 * @param array<int, int|string> $ids IDs.
	 */
	private static function int_list( array $ids ): string {
		return implode( ',', array_map( 'intval', array_values( $ids ) ) );
	}

	/**
	 * Store one item and its problems, replacing what was there (at most 3 queries).
	 *
	 * @param int                              $item_id       Product or variation ID.
	 * @param int                              $product_id The product the item belongs to.
	 * @param string                           $kind             simple, variable or variation.
	 * @param array<int, array<string, mixed>> $problems   Each with rule, level, detail.
	 * @param string                           $checked       UTC Y-m-d H:i:s.
	 */
	public static function write( int $item_id, int $product_id, string $kind, array $problems, string $checked ): bool {
		if ( ! self::ready() ) {
			return true;
		}
		global $wpdb;
		$items  = Lifecycle::items_table();
		$probs  = Lifecycle::problems_table();
		$errors = 0;
		$warns  = 0;
		foreach ( $problems as $problem ) {
			'error' === ( $problem['level'] ?? '' ) ? ++$errors : ++$warns;
		}

		$ok = self::run( $wpdb->prepare( "REPLACE INTO {$items} (item_id, product_id, kind, errors, warnings, checked) VALUES (%d, %d, %s, %d, %d, %s)", $item_id, $product_id, $kind, min( $errors, 255 ), min( $warns, 255 ), $checked ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Our table names.
			&& self::run( $wpdb->prepare( "DELETE FROM {$probs} WHERE item_id = %d", $item_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table name.

		if ( $ok && $problems ) {
			$rows = array();
			foreach ( $problems as $problem ) {
				$rows[] = $wpdb->prepare( '(%d, %d, %s, %s, %s)', $item_id, $product_id, (string) $problem['rule'], (string) $problem['level'], mb_substr( (string) ( $problem['detail'] ?? '' ), 0, 190 ) );
			}
			$ok = self::run( "INSERT INTO {$probs} (item_id, product_id, rule, level, detail) VALUES " . implode( ', ', $rows ) );
		}
		if ( ! $ok ) {
			return false;
		}

		do_action( 'perffeed_item_checked', $item_id, $problems );
		return true;
	}

	/**
	 * Delete every item and problem of the given products (2 queries).
	 *
	 * @param array<int, int|string> $product_ids Product IDs.
	 */
	public static function delete_products( array $product_ids ): bool {
		return self::delete_by( 'product_id', $product_ids );
	}

	/**
	 * Delete the given items and their problems (2 queries).
	 *
	 * @param array<int, int|string> $item_ids Item IDs.
	 */
	public static function delete_items( array $item_ids ): bool {
		return self::delete_by( 'item_id', $item_ids );
	}

	/**
	 * Delete every row of the given products, and the given items, from both tables (2 queries).
	 *
	 * One statement per table for both lists, so a request that trashes a product and a variation
	 * still takes 2 queries. A product's variations carry its product_id, so they go with it.
	 *
	 * @param array<int, int|string> $product_ids Product IDs.
	 * @param array<int, int|string> $item_ids    Items (simple, variable or variation) IDs.
	 */
	public static function delete_rows( array $product_ids, array $item_ids ): bool {
		if ( ! self::ready() ) {
			return true;
		}
		$conditions = array();
		if ( $product_ids ) {
			$conditions[] = 'product_id IN (' . self::int_list( $product_ids ) . ')';
		}
		if ( $item_ids ) {
			$conditions[] = 'item_id IN (' . self::int_list( $item_ids ) . ')';
		}
		if ( ! $conditions ) {
			return true;
		}
		$where = implode( ' OR ', $conditions );
		return self::run( 'DELETE FROM ' . Lifecycle::problems_table() . " WHERE {$where}" )
			&& self::run( 'DELETE FROM ' . Lifecycle::items_table() . " WHERE {$where}" );
	}

	/**
	 * Delete from both tables where a column is in a list; problems first.
	 *
	 * @param string                 $column product_id or item_id (both exist in both tables).
	 * @param array<int, int|string> $ids    IDs.
	 */
	private static function delete_by( string $column, array $ids ): bool {
		if ( ! self::ready() || ! $ids ) {
			return true;
		}
		$list = self::int_list( $ids );
		return self::run( 'DELETE FROM ' . Lifecycle::problems_table() . " WHERE {$column} IN ({$list})" )
			&& self::run( 'DELETE FROM ' . Lifecycle::items_table() . " WHERE {$column} IN ({$list})" );
	}

	/**
	 * Delete a product's variation rows except the ones to keep, with their problems.
	 *
	 * @param int                    $product_id Parent product.
	 * @param array<int, int|string> $keep_ids   Variation IDs to keep; empty deletes all.
	 */
	public static function delete_variations_except( int $product_id, array $keep_ids ): bool {
		if ( ! self::ready() ) {
			return true;
		}
		global $wpdb;
		$items = Lifecycle::items_table();
		$probs = Lifecycle::problems_table();
		$not   = $keep_ids ? ' AND i.item_id NOT IN (' . self::int_list( $keep_ids ) . ')' : '';

		return self::run( $wpdb->prepare( "DELETE p FROM {$probs} p INNER JOIN {$items} i ON i.item_id = p.item_id WHERE i.product_id = %d AND i.kind = 'variation'{$not}", $product_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table names and int list.
			&& self::run( $wpdb->prepare( "DELETE i FROM {$items} i WHERE i.product_id = %d AND i.kind = 'variation'{$not}", $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table name and int list.
	}

	/**
	 * Delete up to $limit items last checked before $before, with their problems (3 queries).
	 *
	 * @param string $before UTC Y-m-d H:i:s.
	 * @param int    $limit   Chunk size.
	 * @return int|false Items deleted, false on error.
	 */
	public static function sweep_chunk( string $before, int $limit = 1000 ) {
		if ( ! self::ready() ) {
			return 0;
		}
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$ids        = $wpdb->get_col( $wpdb->prepare( 'SELECT item_id FROM ' . Lifecycle::items_table() . ' WHERE checked < %s ORDER BY item_id LIMIT %d', $before, max( 1, $limit ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table.
		$failed     = '' !== $wpdb->last_error;
		$wpdb->suppress_errors( $suppressed );
		if ( $failed ) {
			return false;
		}
		if ( ! $ids ) {
			return 0;
		}
		return self::delete_by( 'item_id', $ids ) ? count( $ids ) : false;
	}

	/**
	 * The most rows the items table may hold.
	 */
	public static function cap(): int {
		return max( 1, (int) apply_filters( 'perffeed_max_items', self::DEFAULT_CAP ) );
	}

	/**
	 * Rows in the items table (one query).
	 */
	public static function count(): int {
		if ( ! self::ready() ) {
			return 0;
		}
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::items_table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table.
	}

	/**
	 * Whether the product has its own simple or variable row (one query).
	 *
	 * @param int $product_id Product ID.
	 */
	public static function has_own_row( int $product_id ): bool {
		if ( ! self::ready() ) {
			return false;
		}
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . Lifecycle::items_table() . " WHERE item_id = %d AND kind IN ('simple', 'variable') LIMIT 1", $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table.
	}

	/**
	 * Products with at least one error item, and with at least one warning item (one query).
	 *
	 * @return array{errors:int,warnings:int}
	 */
	public static function product_counts(): array {
		$counts = array(
			'errors'   => 0,
			'warnings' => 0,
		);
		if ( ! self::ready() ) {
			return $counts;
		}
		global $wpdb;
		$row = $wpdb->get_row( 'SELECT COUNT(DISTINCT CASE WHEN errors > 0 THEN product_id END) AS errors, COUNT(DISTINCT CASE WHEN warnings > 0 THEN product_id END) AS warnings FROM ' . Lifecycle::items_table(), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table.
		if ( $row ) {
			$counts['errors']   = (int) $row['errors'];
			$counts['warnings'] = (int) $row['warnings'];
		}
		return $counts;
	}

	/**
	 * Items with each rule's problem; a rule with none is absent (one query).
	 *
	 * @return array<string,int>
	 */
	public static function rule_counts(): array {
		if ( ! self::ready() ) {
			return array();
		}
		global $wpdb;
		return self::pairs( $wpdb->get_results( 'SELECT rule AS k, COUNT(*) AS n FROM ' . Lifecycle::problems_table() . ' GROUP BY rule', ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table.
	}

	/**
	 * Rows per kind and problems per rule, in one query (the Copy diagnostics block; SPEC §10 budget).
	 *
	 * @return array{kinds: array<string,int>, rules: array<string,int>}
	 */
	public static function kind_and_rule_counts(): array {
		$counts = array(
			'kinds' => array(),
			'rules' => array(),
		);
		if ( ! self::ready() ) {
			return $counts;
		}
		global $wpdb;
		$items = Lifecycle::items_table();
		$probs = Lifecycle::problems_table();
		$rows  = $wpdb->get_results( "SELECT 'kind' AS t, kind AS k, COUNT(*) AS n FROM {$items} GROUP BY kind UNION ALL SELECT 'rule', rule, COUNT(*) FROM {$probs} GROUP BY rule", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our tables, named by Lifecycle; one query for both counts.
		foreach ( (array) $rows as $row ) {
			if ( 'kind' === $row['t'] ) {
				$counts['kinds'][ $row['k'] ] = (int) $row['n'];
			} else {
				$counts['rules'][ $row['k'] ] = (int) $row['n'];
			}
		}
		return $counts;
	}

	/**
	 * Items by kind; one query.
	 *
	 * @return array<string,int>
	 */
	public static function kind_counts(): array {
		if ( ! self::ready() ) {
			return array();
		}
		global $wpdb;
		return self::pairs( $wpdb->get_results( 'SELECT kind AS k, COUNT(*) AS n FROM ' . Lifecycle::items_table() . ' GROUP BY kind', ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table.
	}

	/**
	 * The WHERE clause of a Problems tab view (every value prepared).
	 *
	 * @param string                                 $view    errors, warnings or all.
	 * @param string                                 $rule    A rule slug, or ''.
	 * @param int                                    $product Product ID, or 0.
	 * @param array{ids: array<int>, item: int}|null $search  A Search::match() result, or null for no search.
	 */
	private static function view_where( string $view, string $rule, int $product, ?array $search = null ): string {
		global $wpdb;
		$where = array(
			'warnings' => 'warnings > 0',
			'all'      => '( errors > 0 OR warnings > 0 )',
		)[ $view ] ?? 'errors > 0';
		if ( '' !== $rule ) {
			$where .= $wpdb->prepare( ' AND item_id IN ( SELECT item_id FROM ' . Lifecycle::problems_table() . ' WHERE rule = %s )', $rule ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Our table.
		}
		if ( $product > 0 ) {
			$where .= $wpdb->prepare( ' AND product_id = %d', $product );
		}
		return $where . Search::condition( $search );
	}

	/**
	 * One page of the Problems tab, product_id highest first, then item_id (one query).
	 *
	 * @param string                                 $view     errors, warnings or all.
	 * @param string                                 $rule     A rule slug, or ''.
	 * @param int                                    $product  Product ID, or 0.
	 * @param int                                    $page     Page, from 1.
	 * @param int                                    $per_page Rows a page.
	 * @param array{ids: array<int>, item: int}|null $search   A Search::match() result, or null for no search.
	 * @return array<int, array<string, mixed>>
	 */
	public static function page( string $view, string $rule, int $product, int $page, int $per_page = 50, ?array $search = null ): array {
		if ( ! self::ready() ) {
			return array();
		}
		global $wpdb;
		$per_page = max( 1, $per_page );
		$offset   = max( 0, $page - 1 ) * $per_page;
		$where    = self::view_where( $view, $rule, $product, $search );
		$sql      = 'SELECT item_id, product_id, kind, errors, warnings, checked FROM ' . Lifecycle::items_table() . ' WHERE ' . $where . $wpdb->prepare( ' ORDER BY product_id DESC, item_id ASC LIMIT %d OFFSET %d', $per_page, $offset );
		$rows     = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table, $where is prepared.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * How many items a Problems tab view holds (one query).
	 *
	 * @param string                                 $view    errors, warnings or all.
	 * @param string                                 $rule    A rule slug, or ''.
	 * @param int                                    $product Product ID, or 0.
	 * @param array{ids: array<int>, item: int}|null $search  A Search::match() result, or null for no search.
	 */
	public static function page_total( string $view, string $rule, int $product, ?array $search = null ): int {
		if ( ! self::ready() ) {
			return 0;
		}
		global $wpdb;
		$where = self::view_where( $view, $rule, $product, $search );
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::items_table() . ' WHERE ' . $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table, $where is prepared.
	}

	/**
	 * Every problem with its item and product name, for WP-CLI, in one stable order (one query).
	 *
	 * @param string                                 $level   error or warning, or '' for both.
	 * @param string                                 $rule    A rule slug, or ''.
	 * @param int                                    $product Product ID, or 0.
	 * @param array{ids: array<int>, item: int}|null $search  A Search::match() result, or null for no search.
	 * @return array<int, array<string, string|int>>
	 */
	public static function problem_rows( string $level, string $rule, int $product, ?array $search = null ): array {
		if ( ! self::ready() ) {
			return array();
		}
		global $wpdb;
		$where = array();
		if ( '' !== $level ) {
			$where[] = $wpdb->prepare( 'p.level = %s', $level );
		}
		if ( '' !== $rule ) {
			$where[] = $wpdb->prepare( 'p.rule = %s', $rule );
		}
		if ( $product > 0 ) {
			$where[] = $wpdb->prepare( 'p.product_id = %d', $product );
		}
		$extra = Search::condition( $search, 'p.' );
		$sql   = 'SELECT p.product_id, p.item_id, i.kind, COALESCE( po.post_title, \'\' ) AS name, p.rule, p.level, p.detail, i.checked FROM ' . Lifecycle::problems_table() . ' p INNER JOIN ' . Lifecycle::items_table() . " i ON i.item_id = p.item_id LEFT JOIN {$wpdb->posts} po ON po.ID = p.product_id";
		$sql  .= $where ? ' WHERE ' . implode( ' AND ', $where ) . $extra : ( '' !== $extra ? ' WHERE 1 = 1' . $extra : '' );
		$sql  .= ' ORDER BY p.product_id ASC, p.item_id ASC, p.rule ASC';
		$rows  = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our tables, every value prepared.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The problems of the given items, by item (one query).
	 *
	 * @param array<int, int|string> $item_ids Item IDs.
	 * @return array<int, array<int, array{rule:string,level:string,detail:string}>>
	 */
	public static function problems_of( array $item_ids ): array {
		if ( ! self::ready() || ! $item_ids ) {
			return array();
		}
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT item_id, rule, level, detail FROM ' . Lifecycle::problems_table() . ' WHERE item_id IN (' . self::int_list( $item_ids ) . ') ORDER BY item_id, id', ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table, an int list.
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['item_id'] ][] = array(
				'rule'   => (string) $row['rule'],
				'level'  => (string) $row['level'],
				'detail' => (string) $row['detail'],
			);
		}
		return $out;
	}

	/**
	 * A product's items with their problems and, for variations, the variation's attribute summary (one query).
	 * One row for each problem, or one row with a null rule for an item with none; own item first.
	 *
	 * @param int $product_id Product ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function box( int $product_id ): array {
		if ( ! self::ready() ) {
			return array();
		}
		global $wpdb;
		$sql  = 'SELECT i.item_id, i.kind, i.checked, p.rule, p.level, p.detail, v.post_excerpt AS excerpt FROM ' . Lifecycle::items_table() . ' i LEFT JOIN ' . Lifecycle::problems_table() . " p ON p.item_id = i.item_id LEFT JOIN {$wpdb->posts} v ON i.kind = 'variation' AND v.ID = i.item_id WHERE i.product_id = %d ORDER BY i.item_id, p.id";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $product_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our tables.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * How many enabled variations of a product have no item row (one query).
	 *
	 * @param int $product_id Product ID.
	 */
	public static function unchecked_variations( int $product_id ): int {
		if ( ! self::ready() ) {
			return 0;
		}
		global $wpdb;
		$sql = "SELECT COUNT(*) FROM {$wpdb->posts} v LEFT JOIN " . Lifecycle::items_table() . " i ON i.item_id = v.ID WHERE v.post_type = 'product_variation' AND v.post_status = 'publish' AND v.post_parent = %d AND i.item_id IS NULL";
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table and core's.
	}

	/**
	 * Turn k/n rows into k => n.
	 *
	 * @param array<int, array<string, string>>|null $rows Query rows.
	 * @return array<string,int>
	 */
	private static function pairs( $rows ): array {
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row['k'] ] = (int) $row['n'];
		}
		return $out;
	}
}
