<?php
/**
 * Must-use loader for the feed lab (test-only). A spec copies it into wp-content/mu-plugins and removes it afterwards.
 *
 * @package Performant\ProductFeedDiagnostics
 */

require_once WP_PLUGIN_DIR . '/performant-product-feed-diagnostics/tests/fixtures/feed-lab/FeedLab.php';
require_once WP_PLUGIN_DIR . '/performant-product-feed-diagnostics/tests/fixtures/feed-lab/command.php';
require_once WP_PLUGIN_DIR . '/performant-product-feed-diagnostics/tests/fixtures/items/ItemsFixture.php';
require_once WP_PLUGIN_DIR . '/performant-product-feed-diagnostics/tests/fixtures/items/command.php';
