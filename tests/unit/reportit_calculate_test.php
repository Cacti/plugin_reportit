<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * calculate() inserts the variables, earlier results and function calls into
 * each metric formula and calculates it. reportit_evaluate_formula() checks
 * the finished text again, on its own, right before it is calculated.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../setup.php';
	require_once __DIR__ . '/../../lib/funct_shared.php';
	require_once __DIR__ . '/../../lib/funct_validate.php';
	require_once __DIR__ . '/../../lib/const_runtime.php';
	require_once __DIR__ . '/../../lib/funct_calculate.php';

	(function () {
		require __DIR__ . '/../../lib/const_measurands.php';

		foreach (get_defined_vars() as $name => $value) {
			$GLOBALS[$name] = $value;
		}
	})();
});

/**
 * Calculates metrics the way the poller does.
 *
 * @param array $metrics   The formulas by abbreviation, a formula in an array is spanned.
 * @param array $series    The measured values by data source name.
 * @param array $variables The variables.
 * @param array $failed    Reference, the reason each failed metric has no result.
 */
function reportit_test_calculate(array $metrics, array $series = ['traffic_in' => [4, 2, 6]], array $variables = [], array &$failed = []): array {
	$formulas = array_map(fn ($formula) => is_array($formula) ? $formula[0] : $formula, $metrics);
	$spanned  = array_map(fn () => false, array_filter($metrics, 'is_array'));
	$params   = ['rrd_ds_cnt' => count($series), 'rras' => array_keys($series), 'rra_indexes' => array_map(fn () => 1, $metrics)];
	$data     = [1 => array_values($series)];
	$interim  = [];

	foreach (array_keys($series) as $name) {
		foreach (array_keys($metrics) as $abbreviation) {
			$interim[$abbreviation . ':' . $name] = false;
		}
	}

	$functions  = [1 => array_fill_keys($GLOBALS['calc_fct_names'], false)];
	$parameters = [1 => array_fill_keys(array_merge($GLOBALS['calc_fct_names_params'], $GLOBALS['calc_fct_aliases']), false)];

	return calculate($data, $params, $variables, $functions, $formulas, $interim, $parameters, $spanned, $failed);
}

describe('inserting values into a formula', function () {
	it('replaces every use of an earlier metric', function (string $formula, $result) {
		expect(reportit_test_calculate(['AVG' => 'f_avg', 'RESULT' => $formula])['traffic_in']['RESULT'])->toBe($result);
	})->with([
		'product' => ['AVG*AVG', 16],
		'sum'     => ['AVG+AVG+AVG', 12],
		'mixed'   => ['(AVG-AVG)/AVG', 0],
	]);

	it('replaces every use of a metric named like a word of PHP', function (string $name) {
		ob_start();
		$result = reportit_test_calculate([$name => 'f_avg', 'RESULT' => "$name*$name"]);
		$output = ob_get_clean();

		expect($result['traffic_in']['RESULT'])->toBe(16)
			->and($output)->toBe('');
	})->with(['PRINT', 'EXIT', 'DIE', 'INCLUDE', 'REQUIRE', 'NEW', 'CLONE', 'AND', 'NULL', 'NAN']);

	it('replaces every use of a spanned metric', function () {
		expect(reportit_test_calculate(['ALL' => ['f_avg'], 'RESULT' => 'ALL+ALL'])['traffic_in']['RESULT'])->toBe(8);
	});

	it('puts negative values in brackets', function (string $formula, $result) {
		$metrics = ['LOW' => 'f_min', 'ALL' => ['f_min'], 'RESULT' => $formula];
		$series  = ['traffic_in' => [4, -3, 5]];

		expect(reportit_test_calculate($metrics, $series, ['c1v' => '-2', 'maxValue:traffic_in' => -INF])['traffic_in']['RESULT'])->toBe($result);
	})->with([
		'function'  => ['(f_max-f_min)*8', 64.0],
		'again'     => ['f_min-f_min', 0],
		'metric'    => ['5-LOW', 8],
		'interim'   => ['5-LOW:traffic_in', 8],
		'spanned'   => ['5-ALL', 8],
		'variable'  => ['5-c1v', 7],
		'infinite'  => ['5-maxValue', INF],
		'signs'     => ['-LOW*LOW', -9],
	]);

	it('takes whole names when one is the start of another', function () {
		$series    = ['in' => [1], 'in_total' => [2]];
		$variables = ['maxValue:in' => 10, 'maxValue:in_total' => 20, 'maxRRDValue:in' => 30, 'maxRRDValue:in_total' => 40];
		$result    = reportit_test_calculate(['MAX' => 'maxValue+maxRRDValue', 'A' => 'f_avg', 'BA' => 'f_avg+1', 'SUM' => 'BA:in_total+A:in_total+A:in'], $series, $variables);

		expect($result['in']['MAX'])->toBe(40)
			->and($result['in_total']['MAX'])->toBe(60)
			->and($result['in']['SUM'])->toBe(6);
	});

	it('keeps the variable nan apart from the function f_nan', function () {
		$result = reportit_test_calculate(['COUNT' => 'nan+1', 'OTHER' => 'f_nan'], variables: ['nan' => 3]);

		expect($result['traffic_in']['COUNT'])->toBe(4)
			->and($result['traffic_in']['OTHER'])->toBe('NULL');
	});

	it('gives no result for a value that is missing, and goes on', function () {
		$result = reportit_test_calculate(['ONE' => 'maxValue*2', 'TWO' => 'ONE:traffic_out*2', 'THREE' => 'unknown', 'FOUR' => 'f_num']);

		expect($result['traffic_in'])->toBe(['ONE' => 'NULL', 'TWO' => 'NULL', 'THREE' => 'NULL', 'FOUR' => 3]);
	});

	it('gives no result for a division by zero, and goes on', function () {
		expect(reportit_test_calculate(['ONE' => '1/(f_num-3)', 'TWO' => 'f_num'])['traffic_in'])->toBe(['ONE' => 'NULL', 'TWO' => 3]);
	});

	it('gives no result to a metric that uses a failed one', function (string|array $formula) {
		$failed  = [];
		$metrics = ['BAD' => '1/(f_num-3)', 'ALL' => ['1/(f_num-3)'], 'USES' => $formula, 'NEXT' => 'USES+1', 'GOOD' => 'f_num'];
		$result  = reportit_test_calculate($metrics, failed: $failed);
		$used    = is_array($formula) ? $result['_spanned_']['USES'] : $result['traffic_in']['USES'];

		expect($used)->toBe('NULL')
			->and($result['traffic_in']['NEXT'])->toBe('NULL')
			->and($result['traffic_in']['GOOD'])->toBe(3)
			->and(array_keys($failed))->toBe(['BAD', 'ALL', 'USES', 'NEXT'])
			->and($failed['BAD'])->toBe('division by zero')
			->and($failed['NEXT'])->toBe('it uses USES, which has no result');
	})->with([
		'metric'          => ['BAD+1'],
		'interim'         => ['f_num+BAD:traffic_in'],
		'spanned'         => ['ALL*2'],
		'spanned itself'  => [['BAD+1']],
		'in a function'   => ['f_if(1,2,BAD)'],
	]);

	it('gives no result only for the data source that failed', function () {
		$failed = [];
		$result = reportit_test_calculate(['ONE' => '1/(f_num-3)', 'TWO' => 'ONE+1', 'IN' => 'ONE:in+0', 'OUT' => 'ONE:out+0'], ['in' => [1, 2, 3], 'out' => [1, 2]], [], $failed);

		expect($result['in'])->toBe(['ONE' => 'NULL', 'TWO' => 'NULL', 'IN' => 'NULL', 'OUT' => -1])
			->and($result['out'])->toBe(['ONE' => -1, 'TWO' => 0, 'IN' => 'NULL', 'OUT' => -1])
			->and(array_keys($failed))->toBe(['ONE', 'TWO', 'IN']);
	});

	it('keeps the use of a metric that had nothing to calculate with', function () {
		$failed = [];
		$result = reportit_test_calculate(['ONE' => 'f_avg', 'TWO' => 'ONE+1'], ['traffic_in' => []], [], $failed);

		expect($result['traffic_in'])->toBe(['ONE' => 'NULL', 'TWO' => 1])
			->and($failed)->toBe([]);
	});

	it('names the reason of a formula that is refused or cannot be read', function (string $formula, string $reason) {
		$failed = [];

		$GLOBALS['__test_cacti_log'] = [];

		reportit_test_calculate(['ONE' => $formula], ['in' => [1], 'out' => [2]], [], $failed);

		expect($failed)->toBe(['ONE' => $reason])
			->and($GLOBALS['__test_cacti_log'])->toBe([]);
	})->with([
		'unknown name' => ['unknown', 'the formula holds an unknown name'],
		'no function'  => ['f_mode', 'the formula holds more than numbers, operators and functions'],
		'arguments'    => ['f_xth()', 'the formula cannot be calculated'],
	]);
});

describe('formula functions that had no result', function () {
	it('calculates the standard deviation', function (string $formula, array $values, $result) {
		expect(reportit_test_calculate(['RESULT' => $formula], ['traffic_in' => $values])['traffic_in']['RESULT'])->toBe($result);
	})->with([
		'values'     => ['f_sd', [2, 4, 4, 4, 5, 5, 7, 9], 2.0],
		'used twice' => ['f_sd+f_sd', [2, 4, 4, 4, 5, 5, 7, 9], 4.0],
		'one value'  => ['f_sd', [3], 0.0],
		'no value'   => ['f_sd', [], 'NULL'],
	]);

	it('takes the highest value as the 100th percentile', function () {
		expect(reportit_test_calculate(['RESULT' => 'f_xth(100)', 'HALF' => 'f_xth(50)'])['traffic_in'])->toBe(['RESULT' => 6.0, 'HALF' => 4.0]);
	});
});

describe('reportit_evaluate_formula', function () {
	$evaluate = function (string $formula) {
		$array   = [4, 2, 6];
		$f_cache = array_fill_keys($GLOBALS['calc_fct_names'], false);
		$p_cache = [];

		return reportit_evaluate_formula($formula, $array, $f_cache, $p_cache);
	};

	it('calculates numbers, operators, brackets and the formula functions', function (string $formula, $result) use ($evaluate) {
		expect($evaluate($formula))->toBe($result);
	})->with([
		['1+2*(3-1)', 5],
		['1.0E+25/1.0E+25', 1.0],
		['1.5E-5*2', 3.0E-5],
		['.5+5.', 5.5],
		['f_avg+f_max*f_min', 16.0],
		['f_if(f_gt(f_max,5),f_xth(50),(-1))', 4.0],
		['f_if(NULL,1,2)', 2],
		['INF', INF],
	]);

	it('knows each function that is offered for formulas', function () use ($evaluate) {
		$names   = array_merge($GLOBALS['calc_fct_names_params'], $GLOBALS['calc_fct_aliases']);
		$results = [];

		foreach ($names as $name) {
			$results[$name] = is_nan((float) $evaluate($name . '(1,2,3)'));
		}

		expect($names)->toContain('f_isNaN')
			->and(array_keys(array_filter($results)))->toBe([]);
	});

	it('calculates each function without parameters that the help offers', function () {
		$offered = array_keys($GLOBALS['calc_functions']);
		$results = reportit_test_calculate(array_combine(array_map(fn ($name) => 'M' . substr($name, 2), $offered), $offered), ['traffic_in' => [4, 2, 6, 8]])['traffic_in'];
		$failed  = array_filter($results, fn ($result) => $result === 'NULL');

		expect($offered)->toContain('f_avg')
			->and(array_keys($failed))->toBe([])
			->and($GLOBALS['calc_fct_names'])->toContain('f_nan')->toContain('f_mode');
	});

	it('calculates a long formula', function () use ($evaluate) {
		expect($evaluate('1' . str_repeat('+1.5*(2-1)', 5000)))->toBe(7501.0);
	});

	it('refuses everything else without running it', function (string $formula) use ($evaluate) {
		ob_start();
		$result = $evaluate($formula);
		$output = ob_get_clean();

		expect($result)->toBeNan()
			->and($output)->toBe('');
	})->with([
		'', 'print 1', 'print(1)', 'PRINT-1', 'exit', 'die', 'exit(1)', 'include-1', 'require 1', 'new', 'clone 1', '1 and 1', 'sayhi(1)', 'f_avg(1)', 'f_var', 'f_cmp(1,2)',
		'f_avgs', 'xf_avg', 'PHP_VERSION', '$array', '1;1', "'a'", '`a`', '[1]', '(1)(2)', 'NAN(1)', '1(2)', '1 . 2', "1\n", '1//2', '1/*2', '#1', 'f_if', '1+', '--f_avg', '++f_avg', 'f_avg--', '1--2', 'f_avg(...)', 'f_avg(\$array, \$f_cache)', '(1', '<?php', "1\0",
	]);
});
