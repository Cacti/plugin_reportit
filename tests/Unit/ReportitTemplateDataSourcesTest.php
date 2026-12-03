<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Unit coverage for the data source helpers behind the report template save
 * in templates.php. The Cacti database functions are stubs that keep the real
 * signatures and record every call, so these tests assert on the SQL text and
 * on the bound parameters.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../lib/funct_shared.php';
});

beforeEach(function () {
	$GLOBALS['__test_db_calls'] = [];

	reportit_test_set_db_fetch_assoc_return([]);
});

afterEach(function () {
	reportit_test_set_db_fetch_assoc_return([]);
});

/**
 * @return array<int, array{fn: string, sql: string, params: array<int, mixed>}>
 */
function reportit_test_prepared_fetches(): array {
	return array_values(array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return $call['fn'] === 'db_fetch_assoc_prepared';
	}));
}

describe('reportit_get_unused_data_sources()', function () {
	it('binds the data template and every used id as parameters', function () {
		reportit_get_unused_data_sources(7, ['11', '12', '13']);

		$calls = reportit_test_prepared_fetches();

		expect($calls)->toHaveCount(1);
		expect($calls[0]['params'])->toBe([7, '11', '12', '13']);
		expect(substr_count($calls[0]['sql'], '?'))->toBe(4);
		expect($calls[0]['sql'])->toContain('local_data_id = 0')
			->toContain('id NOT IN (?,?,?)');
	});

	it('keeps ids that look like SQL out of the statement text', function () {
		$payload = '1) OR (1=1';

		reportit_get_unused_data_sources(7, [$payload]);

		$calls = reportit_test_prepared_fetches();

		expect($calls[0]['sql'])->not->toContain('OR (1=1')
			->toContain('id NOT IN (?)');
		expect($calls[0]['params'])->toBe([7, $payload]);
	});

	it('leaves out the NOT IN clause when no id is used', function () {
		reportit_get_unused_data_sources(7, []);

		$calls = reportit_test_prepared_fetches();

		expect($calls[0]['sql'])->not->toContain('NOT IN');
		expect($calls[0]['params'])->toBe([7]);
	});

	it('returns the rows of the query', function () {
		$rows = [['id' => '5', 'data_source_name' => 'traffic_in']];

		reportit_test_set_db_fetch_assoc_return($rows);

		expect(reportit_get_unused_data_sources(7, ['4']))->toBe($rows);
	});

	it('returns an empty array when the query fails', function () {
		reportit_test_set_db_fetch_assoc_return(false);

		expect(reportit_get_unused_data_sources(7, ['4']))->toBe([]);
	});
});

describe('reportit_get_measurands_using_data_sources()', function () {
	it('binds the template id and the joined names as parameters', function () {
		reportit_get_measurands_using_data_sources(3, ['traffic_in', 'traffic_out']);

		$calls = reportit_test_prepared_fetches();

		expect($calls)->toHaveCount(1);
		expect($calls[0]['params'])->toBe([3, '(traffic_in|traffic_out)']);
		expect($calls[0]['sql'])->toContain('`template_id` = ?')
			->toContain('`calc_formula` REGEXP ?');
	});

	it('keeps a name with quotes out of the statement text', function () {
		$name = "x') OR ('1'='1";

		reportit_get_measurands_using_data_sources(3, [$name]);

		$calls = reportit_test_prepared_fetches();

		expect($calls[0]['sql'])->not->toContain('OR (')
			->not->toContain("'1'='1");
		expect($calls[0]['params'])->toBe([3, "($name)"]);
	});

	it('returns the abbreviations of the affected measurands', function () {
		reportit_test_set_db_fetch_assoc_return([['abbreviation' => 'avg_in'], ['abbreviation' => 'max_in']]);

		expect(reportit_get_measurands_using_data_sources(3, ['traffic_in']))->toBe(['avg_in', 'max_in']);
	});

	it('returns an empty array when no measurand uses the names or the query fails', function () {
		expect(reportit_get_measurands_using_data_sources(3, ['traffic_in']))->toBe([]);

		reportit_test_set_db_fetch_assoc_return(false);

		expect(reportit_get_measurands_using_data_sources(3, ['traffic_in']))->toBe([]);
	});
});
