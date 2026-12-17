<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Runs one request handler of reportit.php or templates.php in a child PHP
 * process, because the handlers end in exit. The request, session and
 * database fixtures come from REPORTIT_HANDLER_REQUEST; the handler is read
 * from the page source as the other page tests read it, and runs on the stubs
 * of tests/bootstrap-unit.php. When the child exits, the response code, the
 * database writes and the session go to REPORTIT_HANDLER_RESULT.
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(404);

	exit;
}

$reportit_handler_spec = json_decode((string) getenv('REPORTIT_HANDLER_REQUEST'), true);

$_SERVER['REQUEST_METHOD'] = $reportit_handler_spec['method'];
$_GET                      = $reportit_handler_spec['method'] === 'POST' ? [] : $reportit_handler_spec['fields'];
$_POST                     = $reportit_handler_spec['method'] === 'POST' ? $reportit_handler_spec['fields'] : [];
$_REQUEST                  = $reportit_handler_spec['fields'];
$_SESSION                  = $reportit_handler_spec['session'];

function get_request_var($name) {
	return $_REQUEST[$name] ?? '';
}

function get_nfilter_request_var($name) {
	return $_REQUEST[$name] ?? '';
}

function get_filter_request_var($name, $filter = FILTER_VALIDATE_INT, $options = []) {
	return $_REQUEST[$name] ?? '';
}

function isset_request_var($name) {
	return isset($_REQUEST[$name]);
}

function sanitize_unserialize_selected_items($items) {
	return unserialize($items, ['allowed_classes' => false]);
}

function array_to_sql_or($array, $column) {
	return $column . ' IN (' . implode(',', array_map('intval', $array)) . ')';
}

// Cacti core's contract for this function, as in include/csrf.php
function csrf_require_post() {
	if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
		header('Allow: POST');
		http_response_code(405);

		exit;
	}
}

require_once dirname(__DIR__) . '/bootstrap-unit.php';

foreach ($reportit_handler_spec['libraries'] as $library) {
	require_once dirname(__DIR__, 2) . '/' . $library;
}

$GLOBALS['__test_db_fetch_assoc'] = function ($sql) use ($reportit_handler_spec) {
	foreach ($reportit_handler_spec['db_fetch_assoc'] as $match => $rows) {
		if (strpos($sql, $match) !== false) {
			return $rows;
		}
	}

	return [];
};

$GLOBALS['__test_db_fetch_row_prepared'] = function ($sql, $params) use ($reportit_handler_spec) {
	foreach ($reportit_handler_spec['db_fetch_row_prepared'] as $match => $row) {
		if (strpos($sql, $match) !== false) {
			return $row;
		}
	}

	return [];
};

$GLOBALS['__test_db_fetch_cell_prepared'] = function ($sql, $params) use ($reportit_handler_spec) {
	foreach ($reportit_handler_spec['db_fetch_cell_prepared'] as $match => $cell) {
		if (strpos($sql, $match) !== false) {
			return $cell;
		}
	}

	return '';
};

// globals the page dispatcher sets before it calls the handler
foreach ($reportit_handler_spec['globals'] as $name => $value) {
	$GLOBALS[$name] = $value;
}

register_shutdown_function(function () {
	$writes = array_values(array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return in_array($call['fn'], ['db_execute', 'db_execute_prepared'], true);
	}));

	file_put_contents((string) getenv('REPORTIT_HANDLER_RESULT'), json_encode([
		'code'    => http_response_code(),
		'writes'  => array_column($writes, 'sql'),
		'session' => $_SESSION,
	]));

	// the library folder tests/bootstrap-unit.php made for this process
	$library = sys_get_temp_dir() . '/reportit-unit-lib-' . getmypid();

	array_map('unlink', glob($library . '/*.php'));
	rmdir($library);
});

$reportit_handler = $reportit_handler_spec['handler'];

if (!preg_match('/^function ' . preg_quote($reportit_handler, '/') . '\(\): void \{\n.*?^\}\n/ms', plugin_test_read_source($reportit_handler_spec['page']), $reportit_handler_source)) {
	fwrite(STDERR, "$reportit_handler() not found in {$reportit_handler_spec['page']}\n");

	exit(1);
}

// runs the handler as read from this plugin's own page source
eval($reportit_handler_source[0]); // NOSONAR

$reportit_handler();
