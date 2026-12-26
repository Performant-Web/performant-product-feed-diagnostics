<?php
/**
 * The Problems tab: one row per item with a problem (SPEC §8 F5).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Admin;

use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Recheck;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Rules;
use Performant\ProductFeedDiagnostics\Search;
use Performant\ProductFeedDiagnostics\Sources;

/**
 * The list, its views, its filters and its paging. A part of the Admin\Screen component (SPEC §9).
 */
final class ProblemsTab extends \WP_List_Table {

	const PER_PAGE = 50;

	/**
	 * The view: errors, warnings or all.
	 *
	 * @var string
	 */
	private string $view = 'errors';

	/**
	 * The rule filter, or ''.
	 *
	 * @var string
	 */
	private string $rule = '';

	/**
	 * The product filter, or 0.
	 *
	 * @var int
	 */
	private int $product = 0;

	/**
	 * The page, from 1.
	 *
	 * @var int
	 */
	private int $page = 1;

	/**
	 * The search text, or '' for no search.
	 *
	 * @var string
	 */
	private string $search = '';

	/**
	 * The search's match, or null when there is no search or it failed.
	 *
	 * @var array{ids: array<int>, item: int, more: bool, failed: bool}|null
	 */
	private ?array $match = null;

	/**
	 * Whether the search could not be done.
	 *
	 * @var bool
	 */
	private bool $search_failed = false;

	/**
	 * The brand source, for the brand fix.
	 *
	 * @var string
	 */
	private string $brand_source = 'brands';

	/**
	 * Each item's problems, by item ID.
	 *
	 * @var array<int, array<int, array{rule:string,level:string,detail:string}>>
	 */
	private array $problems = array();

	/**
	 * Set up the table (no screen is attached, so no column options).
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'item',
				'plural'   => 'items',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Print the tab for a request's arguments.
	 *
	 * @param array<string, mixed> $request view, rule, product and paged.
	 */
	public static function render( array $request ): void {
		$tab = new self();
		$tab->read( $request );
		if ( false === get_option( Run::LAST, false ) ) {
			return; // The grey header already says nothing has been checked.
		}
		$tab->prepare_items();
		$tab->search_box_form();
		$tab->views();
		if ( $tab->search_failed ) {
			echo '<p class="perffeed-search-note">' . esc_html__( 'The search could not be done.', 'performant-product-feed-diagnostics' ) . '</p>';
		} elseif ( null !== $tab->match && $tab->match['more'] ) {
			echo '<p class="perffeed-search-note">' . esc_html( sprintf( /* translators: %d: 200 */ __( 'Showing problems for the first %d products that match. Search for more of the name to narrow it.', 'performant-product-feed-diagnostics' ), Search::MAX_IDS ) ) . '</p>';
		}
		if ( ! $tab->has_items() ) {
			echo '<p class="perffeed-empty">' . esc_html( $tab->empty_text() ) . '</p>';
			return;
		}
		$tab->display();
	}

	/**
	 * Read the arguments; anything unknown falls back to the default.
	 *
	 * @param array<string, mixed> $request view, rule, product and paged.
	 */
	public function read( array $request ): void {
		$view          = isset( $request['view'] ) ? sanitize_key( (string) $request['view'] ) : '';
		$this->view    = in_array( $view, array( 'warnings', 'all' ), true ) ? $view : 'errors';
		$rule          = isset( $request['rule'] ) ? (string) $request['rule'] : '';
		$this->rule    = in_array( $rule, Rules::slugs(), true ) ? $rule : '';
		$this->product = isset( $request['product'] ) ? absint( $request['product'] ) : 0;
		$this->page    = max( 1, isset( $request['paged'] ) ? absint( $request['paged'] ) : 1 );
		// The request is already unslashed by the screen; Search::text() unslashes again.
		$this->search = Search::text( isset( $request['s'] ) && is_string( $request['s'] ) ? wp_slash( $request['s'] ) : '' );
	}

	/**
	 * The search box (WordPress's own markup), and Clear search when a search is active.
	 */
	public function search_box_form(): void {
		echo '<form method="get" class="perffeed-search">';
		$hidden = array(
			'page' => Screen::SLUG,
			'tab'  => 'problems',
			'view' => $this->view,
		);
		if ( '' !== $this->rule ) {
			$hidden['rule'] = $this->rule;
		}
		if ( $this->product > 0 ) {
			$hidden['product'] = (string) $this->product;
		}
		foreach ( $hidden as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		$label = __( 'Search products', 'performant-product-feed-diagnostics' );
		echo '<p class="search-box"><label class="screen-reader-text" for="perffeed-search-input">' . esc_html( $label ) . ':</label>';
		echo '<input type="search" id="perffeed-search-input" name="s" maxlength="' . (int) Search::MAX_LENGTH . '" value="' . esc_attr( $this->search ) . '">';
		submit_button( $label, '', '', false, array( 'id' => 'perffeed-search-submit' ) );
		if ( '' !== $this->search ) {
			echo ' <a class="perffeed-clear-search" href="' . esc_url( $this->url( array(), false ) ) . '">' . esc_html__( 'Clear search', 'performant-product-feed-diagnostics' ) . '</a>';
		}
		echo '</p></form>';
	}

	/**
	 * The text for a view with nothing in it.
	 */
	private function empty_text(): string {
		if ( '' !== $this->search && ! $this->search_failed ) {
			return $this->search_empty_text();
		}
		if ( 'warnings' === $this->view ) {
			return __( 'No products with warnings.', 'performant-product-feed-diagnostics' );
		}
		if ( 'all' === $this->view ) {
			return __( 'No products with problems.', 'performant-product-feed-diagnostics' );
		}
		return __( 'No products with errors.', 'performant-product-feed-diagnostics' );
	}

	/**
	 * The text for a search that finds no row: no product matches, or the view has none of theirs.
	 */
	private function search_empty_text(): string {
		$match = $this->match ?? array(
			'ids'  => array(),
			'item' => 0,
		);
		if ( ! $match['ids'] && ( 0 === $match['item'] || 0 === Items::page_total( 'all', '', 0, $match ) ) ) {
			/* translators: %s: the search text */
			return sprintf( __( 'No products match "%s".', 'performant-product-feed-diagnostics' ), $this->search );
		}
		if ( 'warnings' === $this->view ) {
			/* translators: %s: the search text */
			return sprintf( __( 'No products with warnings match "%s".', 'performant-product-feed-diagnostics' ), $this->search );
		}
		if ( 'all' === $this->view ) {
			/* translators: %s: the search text */
			return sprintf( __( 'No products with problems match "%s".', 'performant-product-feed-diagnostics' ), $this->search );
		}
		/* translators: %s: the search text */
		return sprintf( __( 'No products with errors match "%s".', 'performant-product-feed-diagnostics' ), $this->search );
	}

	/**
	 * The columns.
	 *
	 * @return array<string, string>
	 */
	public function get_columns() {
		return array(
			'product'  => __( 'Product', 'performant-product-feed-diagnostics' ),
			'problems' => __( 'Problems', 'performant-product-feed-diagnostics' ),
			'checked'  => __( 'Checked', 'performant-product-feed-diagnostics' ),
		);
	}

	/**
	 * Read the page: total, rows, problems and names (4 queries, with the settings 5).
	 */
	public function prepare_items(): void {
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'product' );
		$this->brand_source    = Sources::settings()['brand_source'];
		if ( '' !== $this->search ) {
			$match = Search::match( $this->search );
			if ( $match['failed'] ) {
				$this->search_failed = true;
			} else {
				$this->match = $match;
			}
		}
		$total = Items::page_total( $this->view, $this->rule, $this->product, $this->match );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);
		$this->items = Items::page( $this->view, $this->rule, $this->product, $this->page, self::PER_PAGE, $this->match );

		$ids = array();
		foreach ( $this->items as $row ) {
			$ids[] = (int) $row['product_id'];
			$ids[] = (int) $row['item_id'];
		}
		$this->problems = Items::problems_of( wp_list_pluck( $this->items, 'item_id' ) );
		if ( $ids ) {
			_prime_post_caches( array_values( array_unique( $ids ) ), false, false );
		}
	}

	/**
	 * The views: Errors, Warnings, All. They keep the filters, and show no counts.
	 *
	 * @return array<string, string>
	 */
	protected function get_views() {
		$labels = array(
			'errors'   => __( 'Errors', 'performant-product-feed-diagnostics' ),
			'warnings' => __( 'Warnings', 'performant-product-feed-diagnostics' ),
			'all'      => __( 'All', 'performant-product-feed-diagnostics' ),
		);
		$views  = array();
		foreach ( $labels as $view => $label ) {
			$url            = $this->url( array( 'view' => $view ) );
			$current        = $view === $this->view ? ' class="current" aria-current="page"' : '';
			$views[ $view ] = '<a href="' . esc_url( $url ) . '"' . $current . '>' . esc_html( $label ) . '</a>';
		}
		return $views;
	}

	/**
	 * The tab's address with the filters kept.
	 *
	 * @param array<string, string> $args   Arguments to set.
	 * @param bool                  $search Keep the search.
	 */
	private function url( array $args, bool $search = true ): string {
		$args = $args + array(
			'page' => Screen::SLUG,
			'tab'  => 'problems',
			'view' => $this->view,
		);
		if ( '' !== $this->rule ) {
			$args['rule'] = $this->rule;
		}
		if ( $this->product > 0 ) {
			$args['product'] = (string) $this->product;
		}
		if ( $search && '' !== $this->search ) {
			$args['s'] = $this->search;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * The Product cell: the name with its Edit link, and a variation's attributes.
	 *
	 * @param array<string, mixed> $item The row.
	 */
	public function column_product( $item ): string {
		$product_id = (int) $item['product_id'];
		$post       = get_post( $product_id );
		if ( ! $post ) {
			/* translators: %d: a product ID */
			return esc_html( sprintf( __( 'Product #%d (no longer exists)', 'performant-product-feed-diagnostics' ), $product_id ) );
		}
		$title = '' !== $post->post_title ? $post->post_title : sprintf( '#%d', $product_id );
		$link  = current_user_can( 'edit_post', $product_id ) ? get_edit_post_link( $product_id ) : '';
		$out   = $link ? '<a href="' . esc_url( $link ) . '"><strong>' . esc_html( $title ) . '</strong></a>' : '<strong>' . esc_html( $title ) . '</strong>';
		if ( 'variation' === $item['kind'] ) {
			$variation = get_post( (int) $item['item_id'] );
			$attrs     = $variation ? $variation->post_excerpt : '';
			/* translators: %d: a variation ID */
			$text = sprintf( __( 'Variation #%d', 'performant-product-feed-diagnostics' ), (int) $item['item_id'] );
			$out .= '<br>' . esc_html( '' !== $attrs ? $text . ': ' . $attrs : $text );
		}
		return $out . $this->row_actions( $this->actions_for( $product_id, $item ) );
	}

	/**
	 * The row's actions: "Check again", for a user who can edit the product.
	 *
	 * @param int                  $product_id The product.
	 * @param array<string, mixed> $item       The row.
	 * @return array<string, string>
	 */
	private function actions_for( int $product_id, array $item ): array {
		if ( ! current_user_can( 'edit_post', $product_id ) ) {
			return array();
		}
		$variation = 'variation' === $item['kind'] ? (int) $item['item_id'] : 0;
		return array(
			'check' => '<a href="' . esc_url( Recheck::link( $product_id, $variation ) ) . '">' . esc_html__( 'Check again', 'performant-product-feed-diagnostics' ) . '</a>',
		);
	}

	/**
	 * The Problems cell: errors first, then warnings, each in rule order.
	 *
	 * @param array<string, mixed> $item The row.
	 */
	public function column_problems( $item ): string {
		$found = $this->problems[ (int) $item['item_id'] ] ?? array();
		$out   = '';
		foreach ( array( 'error', 'warning' ) as $level ) {
			foreach ( Rules::all() as $rule ) {
				foreach ( $found as $problem ) {
					if ( $problem['rule'] === $rule['rule'] && $problem['level'] === $level ) {
						$out .= $this->problem( $rule, $problem['detail'] );
					}
				}
			}
		}
		return $out;
	}

	/**
	 * One problem: label, detail, fix and links.
	 *
	 * @param array<string, mixed> $rule   The rule.
	 * @param string               $detail The stored detail.
	 */
	private function problem( array $rule, string $detail ): string {
		$out = '<div class="perffeed-problem"><strong>' . esc_html( $rule['label'] ) . '</strong>';
		if ( '' !== $detail ) {
			$out .= ' <span class="perffeed-detail">' . esc_html( $detail ) . '</span>';
		}
		$out .= '<br>' . esc_html( Rules::fix( $rule['rule'], $this->brand_source ) );
		$out .= ' <a href="' . esc_url( $rule['google'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Google\'s rule', 'performant-product-feed-diagnostics' ) . '</a>';
		if ( '' !== $rule['guide'] ) {
			$out .= ' | <a href="' . esc_url( $rule['guide'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Learn more', 'performant-product-feed-diagnostics' ) . '</a>';
		}
		return $out . '</div>';
	}

	/**
	 * The Checked cell, in the site's formats.
	 *
	 * @param array<string, mixed> $item The row.
	 */
	public function column_checked( $item ): string {
		$time = strtotime( (string) $item['checked'] . ' UTC' );
		if ( false === $time ) {
			return '';
		}
		return esc_html( (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) );
	}

	/**
	 * The page's links keep the filters.
	 *
	 * @param string $which top or bottom.
	 */
	protected function display_tablenav( $which ) {
		echo '<div class="tablenav ' . esc_attr( $which ) . '">';
		$this->pagination( 'top' === $which ? 'top' : 'bottom' );
		echo '</div>';
	}

	/**
	 * Nothing to print when the list is empty; render() prints the empty state.
	 */
	public function no_items(): void {
		echo esc_html( $this->empty_text() );
	}
}
