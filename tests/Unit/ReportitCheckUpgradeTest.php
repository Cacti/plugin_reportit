<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * Unit coverage for reportit_check_upgrade() in setup.php: the page-guard,
 * the "not installed yet" fallthrough, the already-up-to-date branch, and
 * the version-drift branch when the plugin's stored status does not
 * require a full schema upgrade.
 *
 * The version-drift branch for status IN (1, 4) is intentionally NOT
 * covered here: it require_once()s system/upgrade.php, which itself
 * require_once()s Cacti core's real lib/api_scheduler.php - a much larger
 * dependency surface than this suite stubs.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../setup.php';
});

beforeEach(function () {
	$GLOBALS['__test_db_calls']            = [];
	$GLOBALS['__test_db_fetch_row_return'] = [];
	$GLOBALS['__test_registered_hooks']    = [];
	unset($_SERVER['PHP_SELF']);
});

it('short-circuits to true on pages that do not need the version check', function () {
	$_SERVER['PHP_SELF'] = '/cacti/graphs.php';

	expect(reportit_check_upgrade())->toBeTrue();
	expect($GLOBALS['__test_db_calls'])->toBeEmpty();
});

it('runs the check on an allowed page and reports true when nothing is installed yet', function () {
	$_SERVER['PHP_SELF'] = '/cacti/plugins.php';

	expect(reportit_check_upgrade())->toBeTrue();

	$writes = array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return in_array($call['fn'], ['db_execute', 'db_execute_prepared'], true);
	});

	expect($writes)->toBeEmpty();
});

it('reports true and writes nothing when the stored version already matches', function () {
	$_SERVER['PHP_SELF'] = '/cacti/plugins.php';

	$info = plugin_reportit_version();
	reportit_test_set_db_fetch_row_return(['version' => $info['version'], 'status' => 1]);

	expect(reportit_check_upgrade())->toBeTrue();

	$writes = array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return in_array($call['fn'], ['db_execute', 'db_execute_prepared'], true);
	});

	expect($writes)->toBeEmpty();
});

it('updates plugin_config when the version drifts and the stored status does not require a schema upgrade', function () {
	$_SERVER['PHP_SELF'] = '/cacti/plugins.php';

	reportit_test_set_db_fetch_row_return(['version' => '0.0.0', 'status' => 0]);

	expect(reportit_check_upgrade())->toBeTrue();

	// re-registering hooks/realms only happens for status IN (1, 4).
	expect($GLOBALS['__test_registered_hooks'])->toBeEmpty();

	$updates = array_values(array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return $call['fn'] === 'db_execute_prepared' && stripos($call['sql'], 'UPDATE plugin_config') !== false;
	}));

	expect($updates)->toHaveCount(1);

	$info = plugin_reportit_version();

	expect($updates[0]['params'])->toBe([
		$info['longname'],
		$info['author'],
		$info['homepage'],
		$info['version'],
		'0',
	]);
});

it('migrates the legacy report viewer realm to the existing view page', function () {
	require_once __DIR__ . '/../../system/install.php';
	require_once __DIR__ . '/../../system/upgrade.php';

	reportit_system_upgrade('1.1.1');

	$queries = array_column($GLOBALS['__test_db_calls'], 'sql');
	expect($queries)->toContain('UPDATE plugin_realms SET file="view.php" WHERE plugin="reportit" AND file LIKE "view.php%"');
});

describe('splitting the report realms on upgrade to 4.0', function () {
	beforeEach(function () {
		require_once __DIR__ . '/../../system/install.php';
		require_once __DIR__ . '/../../system/upgrade.php';

		$GLOBALS['__test_db_calls']  = [];
		$GLOBALS['__test_sql_saves'] = [];
	});

	afterEach(function () {
		$GLOBALS['__test_db_fetch_cell_prepared'] = null;

		unset($GLOBALS['__test_sql_save_return']);
	});

	function reportit_test_realms(int $create, int $view): void {
		$GLOBALS['__test_db_fetch_cell_prepared'] = fn ($sql, $params) => strpos($sql, 'file = ?') !== false ? $view : $create;
	}

	it('keeps reportit.php for Create Reports and recreates Report Viewing for its users and groups', function () {
		reportit_test_realms(5, 0);

		$GLOBALS['__test_sql_save_return'] = 7;

		reportit_system_upgrade('3.0');

		$writes = array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => $call['fn'] === 'db_execute_prepared' && strpos($call['sql'], 'start_at') === false));
		$starts = array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], 'SET start_at') !== false));

		expect($starts)->toHaveCount(1)
			->and($starts[0]['sql'])->toContain("start_at IS NULL OR start_at = ''")
			->and($starts[0]['params'][0])->toEndWith('00:00:00');

		expect($writes[0]['params'])->toBe(['reportit.php', 'ReportIt - Create Reports', 5])
			->and($GLOBALS['__test_sql_saves'][0]['row'])->toMatchArray(['plugin' => 'reportit', 'file' => 'view.php', 'display' => 'ReportIt - Report Viewing'])
			->and($writes[1]['sql'])->toContain('INSERT IGNORE INTO user_auth_realm')
			->and($writes[1]['params'])->toBe([107, 105])
			->and($writes[2]['sql'])->toContain('INSERT IGNORE INTO user_auth_group_realm')
			->and($writes[2]['params'])->toBe([107, 105]);
	});

	it('keeps an existing Report Viewing realm and still gives it to the holders of Create Reports', function () {
		reportit_test_realms(5, 6);

		reportit_upgrade_realms();

		expect($GLOBALS['__test_sql_saves'])->toBeEmpty()
			->and(array_column($GLOBALS['__test_db_calls'], 'params'))->toBe([['reportit.php', 'ReportIt - Create Reports', 5], [106, 105], [106, 105]]);
	});

	it('does nothing without a Create Reports realm, and grants nothing when Report Viewing cannot be created', function () {
		reportit_test_realms(0, 0);
		reportit_upgrade_realms();

		expect($GLOBALS['__test_db_calls'])->toBeEmpty();

		reportit_test_realms(5, 0);

		$GLOBALS['__test_sql_save_return'] = 0;

		reportit_upgrade_realms();

		expect($GLOBALS['__test_db_calls'])->toHaveCount(1);
	});
});
