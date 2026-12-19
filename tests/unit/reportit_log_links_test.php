<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * Unit coverage for reportit_config_arrays() and reportit_config_settings()
 * in setup.php.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../setup.php';
});

beforeEach(function () {
	$GLOBALS['__test_db_calls'] = [];

	reportit_test_set_db_fetch_assoc_return([]);
});

afterEach(function () {
	reportit_test_set_db_fetch_assoc_return([]);
});

it('links a data item in the log to its edit page in the report that holds it', function () {
	reportit_test_set_db_fetch_assoc_return([
		['id' => '12', 'report_id' => '7', 'description' => 'edge <b> - Traffic'],
		['id' => '12', 'report_id' => '5', 'description' => 'edge <b> - Traffic'],
		['id' => '15', 'report_id' => '6', 'description' => null],
	]);

	$html = reportit_clog_regex_dataitem([' RIDataItem[12, 15,99]', ' RIDataItem[', '12, 15,99', ']']);
	$page = CACTI_PATH_URL . 'plugins/reportit/reportit.php?action=rrdlist_edit&amp;tab=items&amp;id=';

	expect($html)->toBe(
		" RIDataItem[<a href='" . $page . "12&amp;report_id=5'>edge &lt;b&gt; - Traffic</a>]"
		. " RIDataItem[<a href='" . $page . "15&amp;report_id=6'>15</a>]"
		. ' RIDataItem[99]'
	);
});

it('looks up the name of every id in a log entry, not only the first', function (string $callback, string $match) {
	$callback([$match . '3, 4,8]', $match, '3, 4,8', ']']);

	$call = end($GLOBALS['__test_db_calls']);

	expect($call['sql'])->toContain('IN (?,?,?)')
		->and($call['params'])->toBe(['3', '4', '8']);
})->with([
	'reports'    => ['reportit_clog_regex_report', ' RIReport['],
	'data items' => ['reportit_clog_regex_dataitem', ' RIDataItem['],
]);

it('links only to pages the plugin has', function () {
	reportit_test_set_db_fetch_assoc_return([['id' => '3', 'report_id' => '5', 'name' => 'Monthly', 'description' => 'edge']]);

	$html = reportit_clog_regex_report([' RIReport[3]', ' RIReport[', '3', ']']) . reportit_clog_regex_dataitem([' RIDataItem[3]', ' RIDataItem[', '3', ']']);

	preg_match_all('#plugins/reportit/([a-z_]+\\.php)#', $html, $pages);

	expect($pages[1])->toHaveCount(2);

	foreach ($pages[1] as $page) {
		expect(dirname(__DIR__, 2) . '/' . $page)->toBeFile();
	}
});
