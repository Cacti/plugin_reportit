<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * The report archives and their folder setting are gone. A link saved from an
 * earlier version can still carry the number of an archived report.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../lib/funct_shared.php';
	require_once __DIR__ . '/../../lib/funct_validate.php';
	require_once __DIR__ . '/../../lib/funct_online.php';

	if (!defined('CACTI_PATH_URL')) {
		define('CACTI_PATH_URL', '/');
	}

	if (!function_exists('reportit_test_show_graph_overview')) {
		preg_match('/^function show_graph_overview\(\): void \{\n.*?^\}\n/ms', plugin_test_read_source('view.php'), $matches);

		expect($matches)->toHaveCount(1, 'show_graph_overview() not found in view.php');

		// runs the function as read from this plugin's own page source, with the request of the test and keeping the redirect
		$file = tempnam(sys_get_temp_dir(), 'reportit');

		file_put_contents($file, '<?php ' . str_replace(
			['function show_graph_overview(', 'header(', 'get_request_var(', "\texit;"],
			['function reportit_test_show_graph_overview(', 'reportit_test_keep_header(', 'reportit_test_request(', "\treturn;"],
			$matches[0]
		));

		require $file;

		unlink($file);

		function reportit_test_request(string $name): string {
			return $GLOBALS['__test_request'][$name] ?? '';
		}

		function reportit_test_keep_header(string $header): void {
			$GLOBALS['__test_headers'][] = $header;
		}
	}
});

afterEach(function () {
	unset($GLOBALS['__test_headers'], $GLOBALS['__test_request'], $GLOBALS['__test_db_fetch_row_prepared'], $GLOBALS['__test_db_fetch_cell_prepared']);
});

it('shows the graph of the current report for a link to an archived one', function (array $request) {
	$_SESSION['sess_user_id'] = 1;

	$GLOBALS['__test_headers']                = [];
	$GLOBALS['__test_db_fetch_row_prepared']  = fn ($sql) => ['id' => 4, 'template_id' => 2, 'user_id' => '1', 'graph_permission' => 'on', 'public' => '', 'full_name' => 'Admin', 'username' => 'admin', 'start_date' => '2026-01-01', 'end_date' => '2026-01-31'];
	$GLOBALS['__test_db_fetch_cell_prepared'] = fn ($sql) => '12';
	$GLOBALS['__test_request']                = ['id' => '4', 'rrd' => '8'] + $request;

	reportit_test_show_graph_overview();

	expect($GLOBALS['__test_headers'])->toHaveCount(1)
		->and($GLOBALS['__test_headers'][0])->toContain('local_graph_id=12')
		->and($GLOBALS['__test_headers'][0])->toContain('graph_start=' . strtotime('2026-01-01'));
})->with([
	'no archive'           => [[]],
	'current report'       => [['cache' => '-1']],
	'archived report'      => [['cache' => '1700000000']],
]);

it('reads no archive folder', function (string $file) {
	expect(plugin_test_read_source($file))->not->toContain('reportit_arc_folder')
		->and(plugin_test_read_source($file))->not->toContain('PclZip');
})->with(['lib/funct_shared.php', 'view.php', 'poller_reportit.php']);
