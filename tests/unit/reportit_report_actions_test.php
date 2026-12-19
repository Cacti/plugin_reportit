<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

// The report list's bulk actions in lib/funct_reports.php.

beforeAll(function () {
	require_once __DIR__ . '/../../lib/funct_reports.php';
});

afterEach(function () {
	$GLOBALS['__test_db_fetch_row_prepared'] = null;

	unset($GLOBALS['__test_sql_save_return']);
});

it('gives a duplicated report no retry of the mail its original failed to send', function () {
	$GLOBALS['__test_sql_saves']       = [];
	$GLOBALS['__test_sql_save_return'] = 12;

	$GLOBALS['__test_db_fetch_row_prepared'] = fn ($sql, $params) => strpos($sql, 'plugin_reportit_reports') !== false
		? ['id' => 3, 'name' => 'Traffic', 'retry_count' => 2, 'retry_time' => 1700000000]
		: [];

	api_reportit_duplicate_report(3, '<report_title> (1)');

	expect($GLOBALS['__test_sql_saves'][0])->toMatchArray(['table' => 'plugin_reportit_reports'])
		->and($GLOBALS['__test_sql_saves'][0]['row'])->toBe(['id' => 0, 'name' => 'Traffic (1)', 'retry_count' => 0, 'retry_time' => 0]);
});
