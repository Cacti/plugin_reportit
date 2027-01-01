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

describe('the data items of a report', function () {
	beforeEach(function () {
		$GLOBALS['__test_db_calls']               = [];
		$GLOBALS['__test_simple_perms']           = [1];
		$GLOBALS['__test_db_fetch_cell_prepared'] = fn ($sql, $params) => '1';
		$GLOBALS['__test_db_fetch_row_prepared']  = function ($sql, $params) {
			if (strpos($sql, 'plugin_reportit_data_items') !== false) {
				return $params === [11, 3] ? ['id' => '11', 'report_id' => '3', 'start_day' => 'Tuesday', 'end_day' => 'Friday', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'timezone' => 'GMT'] : [];
			}

			return strpos($sql, 'plugin_reportit_reports') !== false ? ['user_id' => '1', 'graph_permission' => 'on'] : [];
		};
	});

	afterEach(function () {
		unset($GLOBALS['__test_simple_perms'], $GLOBALS['__test_db_fetch_cell_prepared'], $GLOBALS['__test_db_fetch_assoc_prepared']);
	});

	/**
	 * @return array[] The recorded writes.
	 */
	function reportit_test_item_writes(): array {
		return array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => preg_match('/^\s*(UPDATE|REPLACE)/', $call['sql']) === 1));
	}

	it('copies the stored settings of an item of the report', function () {
		expect(api_reportit_update_data_source(3, 11))->toBeTrue()
			->and(reportit_test_item_writes()[0]['params'])->toBe(['Tuesday', 'Friday', '08:00:00', '17:00:00', 'GMT', 3]);
	});

	it('writes nothing when the report does not have the item', function () {
		expect(api_reportit_update_data_source(3, 12))->toBeFalse()
			->and(reportit_test_item_writes())->toBe([]);
	});

	it('turns the graph permissions on when a report gets a new owner', function () {
		api_reportit_take_ownership(3, 6);

		$write = reportit_test_item_writes()[0];

		expect($write['sql'])->toContain("graph_permission = 'on'")
			->and($write['params'])->toBe([6, 3]);
	});

	it('adds the data sources that may be added and tells when some were not', function (array $selected, array $addable, bool $all, int $writes) {
		$GLOBALS['__test_db_fetch_assoc_prepared'] = fn ($sql, $params) => array_map(fn ($id) => ['id' => $id], $addable);

		expect(api_reportit_add_data_source(3, $selected))->toBe($all)
			->and(reportit_test_item_writes())->toHaveCount($writes);

		if ($writes > 0) {
			expect(reportit_test_item_writes()[0]['sql'])->toContain('(11 ')->not->toContain('(12 ');
		}
	})->with([
		'all'  => [['11'], ['11'], true, 1],
		'some' => [['11', '12'], ['11'], false, 1],
		'none' => [['12'], [], false, 0],
	]);
});
