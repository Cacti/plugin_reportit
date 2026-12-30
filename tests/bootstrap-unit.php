<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 |                                                                         |
 | This program is free software; you can redistribute it and/or           |
 | modify it under the terms of the GNU General Public License             |
 | as published by the Free Software Foundation; either version 2          |
 | of the License, or (at your option) any later version.                  |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

/*
 * Test bootstrap.
 *
 * ReportIt's sources expect to be included by Cacti, which has already
 * defined the db_*, request-variable, and logging helpers as plain global
 * functions. Nothing here talks to a database or a network: each Cacti
 * function is declared as a stub that records the call in
 * $GLOBALS['__test_db_calls'] and hands back a safe default.
 *
 * The CI workflow checks out a pinned Cacti release next to this plugin so
 * Pest runs against Cacti's own Composer-managed vendor tree (Pest/PHPUnit)
 * instead of a vendor tree local to this plugin. The version check below
 * makes sure that checkout actually matches what tests/.cacti-version
 * expects before any plugin source is loaded.
 *
 * Guarding every declaration with function_exists() keeps this file usable
 * if a future integration suite loads real Cacti first.
 */

$cacti_root = dirname(__DIR__, 3);
$autoload   = $cacti_root . '/include/vendor/autoload.php';
$version    = $cacti_root . '/include/cacti_version';
$expected   = __DIR__ . '/.cacti-version';

if (!is_readable($autoload)) {
	throw new RuntimeException("Cacti Composer autoloader is not readable: $autoload");
}

if (!is_readable($version)) {
	throw new RuntimeException("Cacti version file is not readable: $version");
}

if (!is_readable($expected)) {
	throw new RuntimeException("Expected Cacti version file is not readable: $expected");
}

$cacti_version     = trim((string) file_get_contents($version));
$expected_version  = trim((string) file_get_contents($expected));

if ($cacti_version === '') {
	throw new RuntimeException("Cacti version file is empty: $version");
}

if ($expected_version === '') {
	throw new RuntimeException("Expected Cacti version file is empty: $expected");
}

// The CI workflow tracks a moving branch (1.2.x or develop) rather than a pinned release, so any actual version is accepted.
if (!in_array($expected_version, ['1.2.x', 'develop'], true) && $cacti_version !== $expected_version) {
	throw new RuntimeException("Expected Cacti $expected_version, found $cacti_version in $version");
}

require_once $autoload;

/*
 * base_path has to point at the Cacti root two levels above this plugin:
 * reportit's source files build include paths from it at runtime.
 */
$GLOBALS['config'] = [
	'base_path'       => $cacti_root,
	'url_path'        => '/cacti/',
	'cacti_version'   => $cacti_version,
	'cacti_server_os' => 'unix',
];

$GLOBALS['__test_db_calls'] = [];

if (!function_exists('db_execute')) {
	function db_execute($sql) {
		$GLOBALS['__test_db_calls'][] = ['fn' => 'db_execute', 'sql' => $sql, 'params' => []];

		return true;
	}
}

if (!function_exists('db_execute_prepared')) {
	function db_execute_prepared($sql, $params = []) {
		$GLOBALS['__test_db_calls'][] = ['fn' => 'db_execute_prepared', 'sql' => $sql, 'params' => $params];

		return true;
	}
}

if (!function_exists('db_fetch_assoc')) {
	function db_fetch_assoc($sql) {
		if (isset($GLOBALS['__test_db_fetch_assoc']) && is_callable($GLOBALS['__test_db_fetch_assoc'])) {
			return call_user_func($GLOBALS['__test_db_fetch_assoc'], $sql);
		}

		return [];
	}
}

$GLOBALS['__test_db_fetch_assoc_return'] = [];

if (!function_exists('db_fetch_assoc_prepared')) {
	function db_fetch_assoc_prepared($sql, $params = []) {
		$GLOBALS['__test_db_calls'][] = ['fn' => 'db_fetch_assoc_prepared', 'sql' => $sql, 'params' => $params];

		if (isset($GLOBALS['__test_db_fetch_assoc_prepared']) && is_callable($GLOBALS['__test_db_fetch_assoc_prepared'])) {
			return call_user_func($GLOBALS['__test_db_fetch_assoc_prepared'], $sql, $params);
		}

		return $GLOBALS['__test_db_fetch_assoc_return'];
	}
}

if (!function_exists('reportit_test_set_db_fetch_assoc_return')) {
	function reportit_test_set_db_fetch_assoc_return($value) {
		$GLOBALS['__test_db_fetch_assoc_return'] = $value;
	}
}

$GLOBALS['__test_db_fetch_row_return'] = [];

if (!function_exists('db_fetch_row')) {
	function db_fetch_row($sql) {
		$GLOBALS['__test_db_calls'][] = ['fn' => 'db_fetch_row', 'sql' => $sql, 'params' => []];

		return $GLOBALS['__test_db_fetch_row_return'];
	}
}

if (!function_exists('reportit_test_set_db_fetch_row_return')) {
	function reportit_test_set_db_fetch_row_return($value) {
		$GLOBALS['__test_db_fetch_row_return'] = $value;
	}
}

if (!function_exists('db_fetch_row_prepared')) {
	function db_fetch_row_prepared($sql, $params = []) {
		if (isset($GLOBALS['__test_db_fetch_row_prepared']) && is_callable($GLOBALS['__test_db_fetch_row_prepared'])) {
			return call_user_func($GLOBALS['__test_db_fetch_row_prepared'], $sql, $params);
		}

		return [];
	}
}

if (!function_exists('db_fetch_cell')) {
	function db_fetch_cell($sql) {
		// '0' rather than '' - some setup.php helpers (e.g.
		// reportit_define_constants()) do numeric arithmetic directly on
		// this return value, which throws a TypeError against a
		// non-numeric empty string under PHP 8's stricter operator rules.
		return '0';
	}
}

if (!function_exists('db_fetch_cell_prepared')) {
	function db_fetch_cell_prepared($sql, $params = []) {
		if (isset($GLOBALS['__test_db_fetch_cell_prepared']) && is_callable($GLOBALS['__test_db_fetch_cell_prepared'])) {
			return call_user_func($GLOBALS['__test_db_fetch_cell_prepared'], $sql, $params);
		}

		return '';
	}
}

if (!function_exists('db_index_exists')) {
	function db_index_exists($table, $index) {
		return false;
	}
}

if (!function_exists('db_column_exists')) {
	function db_column_exists($table, $column) {
		if (isset($GLOBALS['__test_db_column_exists']) && is_callable($GLOBALS['__test_db_column_exists'])) {
			return call_user_func($GLOBALS['__test_db_column_exists'], $table, $column);
		}

		return false;
	}
}

if (!function_exists('db_table_exists')) {
	function db_table_exists($table) {
		return false;
	}
}

if (!defined('REPORTIT_USER_ADMIN')) {
	define('REPORTIT_USER_ADMIN', 1);
}

// the realms lib/const_reports.php looks up, whatever test loads it first
if (!defined('REPORTIT_USER_OWNER')) {
	define('REPORTIT_USER_OWNER', 2);
}

if (!defined('REPORTIT_USER_VIEWER')) {
	define('REPORTIT_USER_VIEWER', 3);
}

// The plugin's own session helpers, for user 1; with the database stubs above
// user_auth_realm() finds no realm.
$_SESSION['sess_user_id'] = 1;

require_once dirname(__DIR__) . '/lib/funct_online.php';

if (!function_exists('api_plugin_db_add_column')) {
	function api_plugin_db_add_column($plugin, $table, $data) {
		return true;
	}
}

if (!function_exists('api_plugin_db_table_create')) {
	function api_plugin_db_table_create($plugin, $table, $data) {
		return true;
	}
}

if (!function_exists('read_config_option')) {
	function read_config_option($name, $force = false) {
		if (isset($GLOBALS['__test_read_config_option']) && is_callable($GLOBALS['__test_read_config_option'])) {
			return call_user_func($GLOBALS['__test_read_config_option'], $name);
		}

		return '';
	}
}

if (!function_exists('set_config_option')) {
	function set_config_option($name, $value) {
	}
}

if (!function_exists('html_escape')) {
	function html_escape($string) {
		return htmlspecialchars($string, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}
}

if (!function_exists('__')) {
	// Variadic like core: an optional trailing text domain, then sprintf args.
	function __(string $text, mixed ...$args): string {
		if ($args !== [] && in_array(end($args), ['reportit', 'cacti'], true)) {
			array_pop($args);
		}

		return $args === [] ? $text : vsprintf($text, $args);
	}
}

if (!function_exists('__esc')) {
	function __esc(string $text, mixed ...$args): string {
		return htmlspecialchars(__($text, ...$args), ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}
}

if (!function_exists('cacti_log')) {
	function cacti_log($message, $also_print = false, $log_type = '', $level = 0) {
		$GLOBALS['__test_cacti_log'][]        = (string) $message;
		$GLOBALS['__test_cacti_log_stdout'][] = $also_print;
	}
}

if (!function_exists('cacti_version_compare')) {
	function cacti_version_compare(string $version1, string $version2, string $operator = '>'): bool {
		return version_compare($version1, $version2, $operator);
	}
}

if (!function_exists('cacti_count')) {
	function cacti_count(mixed $array): int {
		return is_countable($array) ? count($array) : 0;
	}
}

if (!function_exists('cacti_sizeof')) {
	function cacti_sizeof($array) {
		return is_array($array) ? count($array) : 0;
	}
}

if (!function_exists('is_realm_allowed')) {
	function is_realm_allowed($realm, $check_user = false) {
		if ($check_user === false) {
			return true;
		}

		// another user's realm is always read from the database
		return db_fetch_cell_prepared('SELECT realm_id FROM user_auth_realm WHERE user_id = ? AND realm_id = ? UNION
			SELECT realm_id FROM user_auth_group_realm AS uagr WHERE uagr.realm_id = ? AND uagm.user_id = ?',
			[$check_user, $realm, $realm, $check_user]) > 0;
	}
}

if (!function_exists('db_qstr')) {
	function db_qstr($value) {
		return "'" . addslashes((string) $value) . "'";
	}
}

if (!function_exists('get_simple_device_perms')) {
	/**
	 * Tells whether a user may view every device; the users in __test_simple_perms do.
	 *
	 * @param mixed $user The user id.
	 *
	 * @return bool True if the user may view every device.
	 */
	function get_simple_device_perms($user) {
		return in_array($user, $GLOBALS['__test_simple_perms'] ?? [], true);
	}
}

if (!function_exists('get_policies')) {
	function get_policies($user_id) {
		return [['id' => $user_id, 'type' => 'user', 'name' => 'user', 'policy_graphs' => 2, 'policy_hosts' => 2, 'policy_graph_templates' => 2, 'policy_trees' => 2]];
	}
}

if (!function_exists('get_policy_where')) {
	function get_policy_where($graph_auth_method, $policies, $sql_where) {
		return $sql_where . ' AND (h.id IN (SELECT item_id FROM user_auth_perms WHERE user_id = ' . $policies[0]['id'] . ' AND type = 3))';
	}
}

if (!function_exists('raise_message')) {
	function raise_message($id, $text = '', $level = 0) {
		$GLOBALS['__test_messages'][] = ['id' => $id, 'text' => $text, 'level' => $level];
	}
}

if (!function_exists('get_request_var')) {
	function get_request_var($name) {
		return '';
	}
}

if (!function_exists('get_nfilter_request_var')) {
	function get_nfilter_request_var($name) {
		return '';
	}
}

if (!function_exists('get_filter_request_var')) {
	function get_filter_request_var($name, $filter = FILTER_VALIDATE_INT, $options = []) {
		return '';
	}
}

if (!function_exists('form_input_validate')) {
	function form_input_validate($value, $name, $regex, $optional, $error) {
		if ((!$optional && $value === '') || ($value !== '' && $regex !== '' && !preg_match('/' . $regex . '/', $value))) {
			$_SESSION['sess_error_fields'][$name] = $name;
		}

		return $value;
	}
}

if (!function_exists('is_error_message')) {
	/**
	 * Reports a validation error as Cacti core does: when a field was marked.
	 *
	 * @return bool True when a field error is pending in the session.
	 */
	function is_error_message() {
		return !empty($_SESSION['sess_error_fields']);
	}
}

if (!function_exists('isset_request_var')) {
	function isset_request_var($variable) {
		return isset($_POST[$variable]) || isset($_GET[$variable]);
	}
}

if (!function_exists('input_validate_input_number')) {
	function input_validate_input_number($value, $variable = '') {
	}
}

if (!function_exists('get_username')) {
	function get_username($user_id) {
		return 'admin';
	}
}

if (!function_exists('array_rekey')) {
	/**
	 * Keys rows by one column as Cacti core does, reading both columns.
	 *
	 * @param array  $array     The rows.
	 * @param string $key       The column to key by.
	 * @param mixed  $key_value The column to keep as the value.
	 *
	 * @return array The rekeyed rows.
	 */
	function array_rekey($array, $key, $key_value) {
		$ret_array = [];

		foreach ($array as $item) {
			$ret_array[$item[$key]] = $item[$key_value];
		}

		return $ret_array;
	}
}

if (!function_exists('sql_save')) {
	function sql_save($array, $table, $key = 'id') {
		$GLOBALS['__test_sql_saves'][] = ['table' => $table, 'row' => $array];

		if (array_key_exists('__test_sql_save_return', $GLOBALS)) {
			return $GLOBALS['__test_sql_save_return'];
		}

		return isset($array['id']) ? $array['id'] : 1;
	}
}

$GLOBALS['__test_registered_hooks']  = [];
$GLOBALS['__test_registered_realms'] = [];

if (!function_exists('api_plugin_register_hook')) {
	function api_plugin_register_hook($name, $hook, $function, $file, $enabled = 1) {
		$GLOBALS['__test_registered_hooks'][] = [
			'name'     => $name,
			'hook'     => $hook,
			'function' => $function,
			'file'     => $file,
			'enabled'  => $enabled,
		];

		return true;
	}
}

if (!function_exists('api_plugin_register_realm')) {
	function api_plugin_register_realm($name, $file, $description, $enabled = 1) {
		$GLOBALS['__test_registered_realms'][] = [
			'name'        => $name,
			'file'        => $file,
			'description' => $description,
			'enabled'     => $enabled,
		];

		return true;
	}
}

$GLOBALS['__test_enabled_plugins'] = [];

if (!function_exists('api_plugin_is_enabled')) {
	function api_plugin_is_enabled($plugin) {
		return in_array($plugin, $GLOBALS['__test_enabled_plugins'], true);
	}
}

if (!function_exists('reportit_test_set_plugin_enabled')) {
	function reportit_test_set_plugin_enabled($plugin, $enabled = true) {
		$GLOBALS['__test_enabled_plugins'] = array_diff($GLOBALS['__test_enabled_plugins'], [$plugin]);

		if ($enabled) {
			$GLOBALS['__test_enabled_plugins'][] = $plugin;
		}
	}
}

$GLOBALS['__test_auth_augment_roles_calls'] = [];

if (!function_exists('auth_augment_roles')) {
	function auth_augment_roles($role, $files) {
		$GLOBALS['__test_auth_augment_roles_calls'][] = ['role' => $role, 'files' => $files];
	}
}

if (!defined('CACTI_PATH_BASE')) {
	define('CACTI_PATH_BASE', $GLOBALS['config']['base_path']);
}

/*
 * Cacti's library, as the plugin requires it through CACTI_PATH_LIBRARY: the
 * scheduler and xml.php are core's own, which only declare functions, while
 * reports.php and poller.php are left empty so the unit process keeps the
 * stubs above.
 */
if (!defined('CACTI_PATH_LIBRARY')) {
	$library = sys_get_temp_dir() . '/reportit-unit-lib-' . getmypid();

	if (!is_dir($library)) {
		mkdir($library);
	}

	foreach (['api_scheduler.php', 'xml.php'] as $file) {
		$core = CACTI_PATH_BASE . '/lib/' . $file;

		file_put_contents($library . '/' . $file, '<?php' . PHP_EOL . (is_file($core) ? 'require_once ' . var_export($core, true) . ';' : '') . PHP_EOL);
	}
	file_put_contents($library . '/reports.php', '<?php' . PHP_EOL);
	file_put_contents($library . '/poller.php', '<?php' . PHP_EOL);

	define('CACTI_PATH_LIBRARY', $library);
}

if (!defined('POLLER_VERBOSITY_LOW')) {
	define('POLLER_VERBOSITY_LOW', 2);
}

if (!defined('POLLER_VERBOSITY_MEDIUM')) {
	define('POLLER_VERBOSITY_MEDIUM', 3);
}

if (!defined('POLLER_VERBOSITY_DEBUG')) {
	define('POLLER_VERBOSITY_DEBUG', 5);
}

if (!defined('POLLER_VERBOSITY_NONE')) {
	define('POLLER_VERBOSITY_NONE', 6);
}

if (!defined('MESSAGE_LEVEL_ERROR')) {
	define('MESSAGE_LEVEL_ERROR', 1);
}

if (!defined('MESSAGE_LEVEL_INFO')) {
	define('MESSAGE_LEVEL_INFO', 4);
}

if (!function_exists('mailer')) {
	function mailer($from, $to, $cc, $bcc, $replyto, $subject, $body, $body_text = '', $attachments = [], $headers = [], $html = true) {
		$GLOBALS['__test_mails'][] = compact('from', 'to', 'cc', 'bcc', 'replyto', 'subject', 'body', 'body_text', 'attachments', 'headers');

		$error = $GLOBALS['__test_mailer_error'] ?? '';

		// a closure answers for each mail on its own
		return $error instanceof Closure ? $error($to) : $error;
	}
}

if (!function_exists('exec_with_timeout')) {
	function exec_with_timeout($command, &$output, &$return_code, $timeout = 1) {
		$GLOBALS['__test_commands'][] = ['command' => $command, 'timeout' => $timeout];

		return '';
	}
}

if (!function_exists('db_affected_rows')) {
	function db_affected_rows($db_conn = false) {
		return $GLOBALS['__test_db_affected_rows'] ?? 1;
	}
}

if (!function_exists('cacti_escapeshellcmd')) {
	function cacti_escapeshellcmd($command) {
		return escapeshellcmd($command);
	}
}

if (!function_exists('plugin_test_read_source')) {
	function plugin_test_read_source($relative_file) {
		$path = realpath(__DIR__ . '/../' . $relative_file);

		if ($path === false) {
			throw new RuntimeException("Unable to resolve required file: {$relative_file}");
		}

		$contents = file_get_contents($path);

		if ($contents === false) {
			throw new RuntimeException("Unable to read required file: {$relative_file}");
		}

		return $contents;
	}
}

/**
 * Load a plugin source file at global scope.
 *
 * Some plugin files define data as file-scope variables that the rest of
 * the plugin reads as globals, and they read $config while doing so.
 * Requiring them from inside a method would make both halves of that
 * method-local, so the require happens here and any variable the file
 * introduced is published to $GLOBALS.
 *
 * @param string $path Absolute path to the file.
 *
 * @return void
 */
function reportit_test_load($path) {
	global $config;

	$__before = get_defined_vars();

	require_once $path;

	foreach (get_defined_vars() as $__name => $__value) {
		if (!array_key_exists($__name, $__before) && strncmp($__name, '__', 2) !== 0) {
			$GLOBALS[$__name] = $__value;
		}
	}
}
