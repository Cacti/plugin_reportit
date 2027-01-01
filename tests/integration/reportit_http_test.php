<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * tests/ ships inside the plugin directory, so this file must do nothing when
 * a web server is asked for it, or when PHP runs it outside the test runner.
 * It reads no request data and takes every setting from the environment.
 */
if (!function_exists('beforeAll')) {
	if (PHP_SAPI !== 'cli') {
		http_response_code(404);
	}

	exit;
}

/*
 * Database and end-to-end coverage of the report template save and the
 * confirmation pages against a running Cacti with this plugin installed: the
 * data source helpers run through Cacti's CLI bootstrap against the real
 * database, and real logins, CSRF tokens and requests to templates.php and
 * reportit.php. Skipped unless these environment variables are set:
 *
 *   REPORTIT_E2E_HOST     host and port the web server listens on
 *   REPORTIT_E2E_SCHEME   scheme for that host, defaults to http
 *   REPORTIT_E2E_DB_HOST  database host
 *   REPORTIT_E2E_DB_NAME  database name
 *   REPORTIT_E2E_DB_USER  database user
 *   REPORTIT_E2E_DB_PASS  database password
 *   REPORTIT_E2E_CACTI    Cacti root directory; defaults to two levels above
 *                         the plugin
 *
 * The test creates local users named e2e_reportit_*, templates, reports and
 * data source rows named e2e-reportit-* or rit_e2e_*, and removes them again.
 * Do not run it against a production installation.
 */

const REPORTIT_E2E_PASS = 'e2e-pass-1';

/*
 * Realm ids in user_auth_realm. The plugin realm id is 100 plus its row in
 * plugin_realms.
 */
const REPORTIT_E2E_REALM_CONSOLE = 8;

/*
 * The data template the fixture data sources belong to. It does not need a
 * data_template row: the save only reads data_template_rrd.
 */
const REPORTIT_E2E_DATA_TEMPLATE = 999001;

/**
 * Reads the environment configuration for the end-to-end tests.
 *
 * @return array<string, string>|null The settings, or null when the stack is not configured.
 */
function reportit_e2e_config(): ?array {
	$host = getenv('REPORTIT_E2E_HOST');
	$db   = getenv('REPORTIT_E2E_DB_NAME');

	if ($host === false || $host === '' || $db === false || $db === '') {
		return null;
	}

	return [
		'base'  => (getenv('REPORTIT_E2E_SCHEME') ?: 'http') . '://' . $host,
		'dsn'   => 'mysql:host=' . (getenv('REPORTIT_E2E_DB_HOST') ?: '127.0.0.1') . ';dbname=' . $db,
		'user'  => (string) getenv('REPORTIT_E2E_DB_USER'),
		'pass'  => (string) getenv('REPORTIT_E2E_DB_PASS'),
		'cacti' => getenv('REPORTIT_E2E_CACTI') ?: dirname(__DIR__, 4),
	];
}

/**
 * Minimal cookie-keeping HTTP client; redirects are reported, not followed.
 */
final class ReportitE2eClient {
	/** @var array<string, string> */
	private array $cookies = [];

	private string $base;

	public function __construct(string $base) {
		$this->base = $base;
	}

	/**
	 * @param array<string, mixed> $fields
	 *
	 * @return array{status: int, location: string, body: string}
	 */
	public function request(string $method, string $path, array $fields = []): array {
		$header = "User-Agent: reportit-e2e\r\n";

		foreach ($this->cookies as $name => $value) {
			$header .= "Cookie: $name=$value\r\n";
		}

		$http = [
			'method'          => $method,
			'ignore_errors'   => true,
			'follow_location' => 0,
			'timeout'         => 120,
		];

		if ($method === 'POST') {
			$header .= "Content-Type: application/x-www-form-urlencoded\r\n";
			$http['content'] = http_build_query($fields);
		}

		$http['header'] = $header;

		$body = file_get_contents($this->base . $path, false, stream_context_create(['http' => $http]));

		$status   = 0;
		$location = '';

		foreach ($http_response_header ?? [] as $line) {
			if (preg_match('#^HTTP/\S+ (\d+)#', $line, $m)) {
				$status = (int) $m[1];
			} elseif (stripos($line, 'Location:') === 0) {
				$location = trim(substr($line, 9));
			} elseif (stripos($line, 'Set-Cookie:') === 0 && preg_match('/^Set-Cookie:\s*([^=;\s]+)=([^;]*)/i', $line, $m)) {
				$this->cookies[$m[1]] = $m[2];
			}
		}

		return ['status' => $status, 'location' => $location, 'body' => (string) $body];
	}

	public function login(string $user, string $pass): bool {
		$page = $this->request('GET', '/index.php');

		if (!preg_match('/name=.__csrf_magic. value="([^"]+)"/', $page['body'], $m)) {
			return false;
		}

		$result = $this->request('POST', '/index.php', [
			'__csrf_magic'   => $m[1],
			'action'         => 'login',
			'login_username' => $user,
			'login_password' => $pass,
		]);

		return $result['status'] === 302;
	}

	/**
	 * Sends a POST carrying a valid CSRF token taken from the same page.
	 *
	 * @param array<string, mixed> $fields
	 *
	 * @return array{status: int, location: string, body: string}
	 */
	public function post(string $path, array $fields): array {
		$page = $this->request('GET', $path);

		preg_match('/csrfMagicToken\s*=\s*[\'"]([^\'"]+)[\'"]/', $page['body'], $m);

		$fields['__csrf_magic'] = $m[1] ?? '';

		return $this->request('POST', $path, $fields);
	}
}

function reportit_e2e_db(): PDO {
	static $pdo = null;

	if ($pdo === null) {
		$config = reportit_e2e_config();

		$pdo = new PDO($config['dsn'], $config['user'], $config['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
	}

	return $pdo;
}

/**
 * @param array<int, mixed> $params
 *
 * @return mixed
 */
function reportit_e2e_cell(string $sql, array $params = []) {
	$stmt = reportit_e2e_db()->prepare($sql);
	$stmt->execute($params);

	return $stmt->fetchColumn();
}

/**
 * @param array<int, mixed> $params
 *
 * @return array<int, array<string, mixed>>
 */
function reportit_e2e_rows(string $sql, array $params = []): array {
	$stmt = reportit_e2e_db()->prepare($sql);
	$stmt->execute($params);

	return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * @param array<int, mixed> $params
 */
function reportit_e2e_exec(string $sql, array $params = []): void {
	reportit_e2e_db()->prepare($sql)->execute($params);
}

function reportit_e2e_realm(string $file): int {
	return 100 + (int) reportit_e2e_cell('SELECT id FROM plugin_realms WHERE plugin = ? AND file = ?', ['reportit', $file]);
}

/**
 * Creates (or recreates) a local user with exactly the given realms.
 *
 * @param int[] $realms
 */
function reportit_e2e_make_user(string $name, array $realms): int {
	reportit_e2e_drop_user($name);

	reportit_e2e_exec(
		'INSERT INTO user_auth (username, password, realm, full_name, must_change_password, enabled, login_opts) VALUES (?, ?, 0, ?, ?, ?, 1)',
		[$name, password_hash(REPORTIT_E2E_PASS, PASSWORD_DEFAULT), $name, '', 'on']
	);

	$id = (int) reportit_e2e_cell('SELECT id FROM user_auth WHERE username = ?', [$name]);

	foreach ($realms as $realm) {
		reportit_e2e_exec('INSERT INTO user_auth_realm (user_id, realm_id) VALUES (?, ?)', [$id, $realm]);
	}

	return $id;
}

function reportit_e2e_drop_user(string $name): void {
	$id = (int) reportit_e2e_cell('SELECT id FROM user_auth WHERE username = ?', [$name]);

	if ($id === 0) {
		return;
	}

	foreach (['user_auth_realm', 'user_auth_perms', 'settings_user'] as $table) {
		reportit_e2e_exec("DELETE FROM $table WHERE user_id = ?", [$id]);
	}

	reportit_e2e_exec('DELETE FROM user_auth WHERE id = ?', [$id]);
}

/**
 * Creates the two data sources of the fixture data template.
 *
 * @return array<string, int> data source ids keyed by data source name
 */
function reportit_e2e_make_data_sources(): array {
	$ids = [];

	foreach (['rit_e2e_in', 'rit_e2e_out'] as $name) {
		reportit_e2e_exec('INSERT INTO data_template_rrd (local_data_id, data_template_id, data_source_name) VALUES (0, ?, ?)', [REPORTIT_E2E_DATA_TEMPLATE, $name]);

		$ids[$name] = (int) reportit_e2e_cell('SELECT MAX(id) FROM data_template_rrd WHERE data_template_id = ? AND data_source_name = ?', [REPORTIT_E2E_DATA_TEMPLATE, $name]);
	}

	return $ids;
}

/**
 * Creates a report template that uses both data sources and one measurand
 * whose formula reads the "out" data source.
 *
 * @param array<string, int> $sources
 */
function reportit_e2e_make_template(string $name, array $sources, string $formula = '|rit_e2e_out|*8'): int {
	reportit_e2e_exec(
		'INSERT INTO plugin_reportit_templates (name, author, version, description, data_template_id, locked, enabled) VALUES (?, ?, ?, ?, ?, ?, ?)',
		[$name, 'e2e', '1.0', $name, REPORTIT_E2E_DATA_TEMPLATE, '', 'on']
	);

	$id = (int) reportit_e2e_cell('SELECT MAX(id) FROM plugin_reportit_templates WHERE name = ?', [$name]);

	foreach ($sources as $source => $source_id) {
		reportit_e2e_exec(
			'INSERT INTO plugin_reportit_data_source_items (id, template_id, data_template_id, data_source_name, data_source_alias) VALUES (?, ?, ?, ?, ?)',
			[$source_id, $id, REPORTIT_E2E_DATA_TEMPLATE, $source, '']
		);
	}

	reportit_e2e_exec(
		'INSERT INTO plugin_reportit_measurands (template_id, name, abbreviation, calc_formula, unit) VALUES (?, ?, ?, ?, ?)',
		[$id, 'e2e-reportit-measurand', 'e2eavg', $formula, 'bit']
	);

	return $id;
}

function reportit_e2e_make_report(string $name, int $user_id, int $template_id): int {
	reportit_e2e_exec('INSERT INTO plugin_reportit_reports (user_id, name, template_id, state) VALUES (?, ?, ?, 0)', [$user_id, $name, $template_id]);

	return (int) reportit_e2e_cell('SELECT MAX(id) FROM plugin_reportit_reports WHERE name = ?', [$name]);
}

function reportit_e2e_cleanup(): void {
	reportit_e2e_exec("DELETE FROM plugin_reportit_variables WHERE template_id IN (SELECT id FROM plugin_reportit_templates WHERE name LIKE 'e2e-reportit%')");
	reportit_e2e_exec("DELETE FROM plugin_reportit_data_source_items WHERE template_id IN (SELECT id FROM plugin_reportit_templates WHERE name LIKE 'e2e-reportit%')");
	reportit_e2e_exec("DELETE FROM plugin_reportit_measurands WHERE template_id IN (SELECT id FROM plugin_reportit_templates WHERE name LIKE 'e2e-reportit%')");
	reportit_e2e_exec("DELETE FROM plugin_reportit_data_items WHERE report_id IN (SELECT id FROM plugin_reportit_reports WHERE name LIKE 'e2e-reportit%')");
	reportit_e2e_exec('DELETE FROM plugin_reportit_data_items WHERE report_id = 0 AND id = 990003');
	reportit_e2e_exec("DELETE FROM plugin_reportit_reports WHERE name LIKE 'e2e-reportit%'");
	reportit_e2e_exec("DELETE FROM plugin_reportit_templates WHERE name LIKE 'e2e-reportit%'");
	reportit_e2e_exec('DELETE FROM data_template_rrd WHERE data_template_id = ?', [REPORTIT_E2E_DATA_TEMPLATE]);
}

/**
 * Returns the logged-in client for a fixture user, logging in on first use.
 */
function reportit_e2e_client(string $user): ReportitE2eClient {
	static $clients = [];

	if (!isset($clients[$user])) {
		$client = new ReportitE2eClient(reportit_e2e_config()['base']);

		expect($client->login($user, REPORTIT_E2E_PASS))->toBeTrue("login as $user failed");

		$clients[$user] = $client;
	}

	return $clients[$user];
}

/**
 * Runs the data source helpers through the real Cacti CLI bootstrap.
 *
 * @param array<string, mixed> $args
 *
 * @return array{status: int, output: string, json: array<string, mixed>|null}
 */
function reportit_e2e_cli(array $args): array {
	$script = reportit_e2e_config()['cacti'] . '/plugins/reportit/tests/integration/data_sources_cli.php';
	$output = [];
	$status = 0;

	exec(escapeshellarg(PHP_BINARY) . ' -q ' . escapeshellarg($script) . ' ' . escapeshellarg((string) json_encode($args)) . ' 2>&1', $output, $status);

	$text = implode("\n", $output);

	return ['status' => $status, 'output' => $text, 'json' => json_decode($text, true)];
}

function reportit_e2e_log_size(): ?int {
	$log = reportit_e2e_config()['cacti'] . '/log/cacti.log';

	return (is_file($log) && is_writable($log)) ? (int) filesize($log) : null;
}

/**
 * The fields a browser posts when it saves a report template.
 *
 * @param array<string, int> $enabled data source ids to mark as selected, keyed by data source name
 *
 * @return array<string, mixed>
 */
function reportit_e2e_template_form(int $template_id, string $name, array $enabled): array {
	$fields = [
		'action'                  => 'save',
		'save_component_template' => '1',
		'id'                      => (string) $template_id,
		'name'                    => $name,
		'author'                  => 'e2e',
		'version'                 => '1.0',
		'description'             => $name,
		'pre_filter'              => '',
		'data_template_id'        => (string) REPORTIT_E2E_DATA_TEMPLATE,
		'enabled'                 => 'on',
	];

	foreach ($enabled as $source_id) {
		$fields['ds_enabled__' . $source_id] = 'on';
		$fields['ds_alias__' . $source_id]   = '';
	}

	return $fields;
}

beforeAll(function () {
	if (reportit_e2e_config() === null) {
		return;
	}

	$console   = REPORTIT_E2E_REALM_CONSOLE;
	$templates = reportit_e2e_realm('templates.php');
	$reports   = reportit_e2e_realm('reportit.php');
	$viewing   = reportit_e2e_realm('view.php');

	reportit_e2e_make_user('e2e_reportit_admin', [$console, $templates, $reports, $viewing]);
	reportit_e2e_make_user('e2e_reportit_console', [$console]);
	reportit_e2e_make_user('e2e_reportit_owner', [$console, $reports, $viewing]);
});

afterAll(function () {
	if (reportit_e2e_config() === null) {
		return;
	}

	reportit_e2e_cleanup();
	reportit_e2e_drop_user('e2e_reportit_admin');
	reportit_e2e_drop_user('e2e_reportit_console');
	reportit_e2e_drop_user('e2e_reportit_owner');
});

beforeEach(function () {
	if (reportit_e2e_config() === null) {
		$this->markTestSkipped('Set REPORTIT_E2E_HOST and REPORTIT_E2E_DB_NAME to run the end-to-end tests.');
	}

	reportit_e2e_cleanup();

	$this->sources = reportit_e2e_make_data_sources();
	$this->log     = reportit_e2e_log_size();
});

afterEach(function () {
	if (reportit_e2e_config() === null || $this->log === null) {
		return;
	}

	// The validation tests make core log a backtrace on purpose.
	$handle = fopen(reportit_e2e_config()['cacti'] . '/log/cacti.log', 'r+');

	if ($handle !== false) {
		ftruncate($handle, $this->log);
		fclose($handle);
	}
});

describe('the devices a report may use', function () {
	beforeEach(function () {
		$this->template = reportit_e2e_make_template('e2e-reportit-policy', $this->sources, 'f_avg');
		$this->owner    = (int) reportit_e2e_cell('SELECT id FROM user_auth WHERE username = ?', ['e2e_reportit_owner']);
		$this->admin    = (int) reportit_e2e_cell('SELECT id FROM user_auth WHERE username = ?', ['e2e_reportit_admin']);
		$this->report   = reportit_e2e_make_report('e2e-reportit-devices', $this->owner, $this->template);
		$this->method   = reportit_e2e_rows("SELECT value FROM settings WHERE name = 'graph_auth_method'");

		foreach ([990201 => 'e2e-open', 990202 => 'e2e-closed', 990203 => 'e2e-spare'] as $id => $name) {
			reportit_e2e_exec("INSERT INTO host (id, description, hostname) VALUES (?, ?, 'localhost')", [$id, $name]);
			reportit_e2e_exec('INSERT INTO data_local (id, data_template_id, host_id) VALUES (?, ?, ?)', [$id, REPORTIT_E2E_DATA_TEMPLATE, $id]);
			reportit_e2e_exec("INSERT INTO data_template_data (local_data_id, data_template_id, name, name_cache) VALUES (?, ?, 'e2e', ?)", [$id, REPORTIT_E2E_DATA_TEMPLATE, $name . '-source']);
		}

		reportit_e2e_limit_devices($this->owner, [990201, 990203]);
	});

	afterEach(function () {
		if (reportit_e2e_config() === null) {
			return;
		}

		reportit_e2e_exec('DROP TABLE IF EXISTS plugin_reportit_results_' . $this->report);
		reportit_e2e_exec('DELETE FROM host WHERE id BETWEEN 990201 AND 990203');
		reportit_e2e_exec('DELETE FROM data_local WHERE id BETWEEN 990201 AND 990204');
		reportit_e2e_exec('DELETE FROM graph_local WHERE id = 990204');
		reportit_e2e_exec("DELETE FROM reports_queued WHERE name = 'e2e-reportit'");
		reportit_e2e_exec("DELETE FROM reports_log WHERE name = 'e2e-reportit'");
		reportit_e2e_exec('DELETE FROM graph_templates_graph WHERE local_graph_id = 990204');
		reportit_e2e_exec('DELETE FROM graph_templates_item WHERE local_graph_id = 990204');
		reportit_e2e_exec('DELETE FROM data_template_data WHERE data_template_id = ?', [REPORTIT_E2E_DATA_TEMPLATE]);
		reportit_e2e_exec("DELETE FROM user_auth_group WHERE name = 'e2e-reportit'");
		reportit_e2e_exec('DELETE FROM user_auth_group_members WHERE user_id = ?', [$this->owner]);
		reportit_e2e_exec('DELETE FROM user_auth_group_realm WHERE group_id NOT IN (SELECT id FROM user_auth_group)');

		reportit_e2e_limit_devices($this->owner, null);
		reportit_e2e_limit_devices($this->admin, null);

		reportit_e2e_exec("DELETE FROM settings WHERE name = 'graph_auth_method'");

		foreach ($this->method as $setting) {
			reportit_e2e_exec("INSERT INTO settings (name, value) VALUES ('graph_auth_method', ?)", [$setting['value']]);
		}
	});

	/**
	 * Lets a user view only the given devices, or every device again.
	 *
	 * @param int[]|null $devices
	 */
	function reportit_e2e_limit_devices(int $user, ?array $devices): void {
		$policy = $devices === null ? 1 : 2;

		reportit_e2e_exec('UPDATE user_auth SET policy_graphs = ?, policy_hosts = ?, policy_graph_templates = ? WHERE id = ?', [$policy, $policy, $policy, $user]);
		reportit_e2e_exec('DELETE FROM user_auth_perms WHERE user_id = ?', [$user]);

		foreach ($devices ?? [] as $device) {
			reportit_e2e_exec('INSERT INTO user_auth_perms (user_id, item_id, type) VALUES (?, ?, 3)', [$user, $device]);
		}
	}

	/**
	 * @param int[] $items
	 */
	function reportit_e2e_add_items(int $report, array $items): void {
		foreach ($items as $item) {
			reportit_e2e_exec('INSERT INTO plugin_reportit_data_items (id, report_id) VALUES (?, ?)', [$item, $report]);
		}
	}

	/**
	 * Gives a report the results of an earlier run.
	 *
	 * @param array<int, float|int> $results The results, keyed by data source id.
	 */
	function reportit_e2e_make_results(int $report, int $template, array $results): void {
		$metric = (int) reportit_e2e_cell('SELECT id FROM plugin_reportit_measurands WHERE template_id = ?', [$template]);
		$table  = 'plugin_reportit_results_' . $report;

		reportit_e2e_exec("UPDATE plugin_reportit_measurands SET visible = 'on', data_precision = 2 WHERE id = ?", [$metric]);
		reportit_e2e_exec("UPDATE plugin_reportit_reports SET ds_description = 'rit_e2e_out', rs_def = ?, last_started = '2026-01-03 06:00:00', last_runtime = 77, start_date = '2026-01-01', end_date = '2026-01-02' WHERE id = ?", [$metric . '-1', $report]);
		reportit_e2e_exec("DROP TABLE IF EXISTS $table");
		reportit_e2e_exec("CREATE TABLE $table (id INT NOT NULL PRIMARY KEY, rit_e2e_out__$metric DOUBLE)");

		foreach ($results as $id => $result) {
			reportit_e2e_exec("INSERT INTO $table VALUES (?, ?)", [$id, $result]);
		}
	}

	/**
	 * @return int[] The ids of the data items a report has.
	 */
	function reportit_e2e_items(int $report): array {
		return array_map('intval', array_column(reportit_e2e_rows('SELECT id FROM plugin_reportit_data_items WHERE report_id = ? ORDER BY id', [$report]), 'id'));
	}

	/**
	 * Opens the data item list of a report.
	 *
	 * @return array<int, string> The text of each row, keyed by data source id.
	 */
	function reportit_e2e_item_list(string $user, int $report, string $filter = ''): array {
		$result = reportit_e2e_client($user)->request('GET', '/plugins/reportit/reportit.php?action=report_edit&tab=items&id=' . $report . '&associated=true&filter=' . $filter);

		preg_match_all("/<tr[^>]*id='line(\\d+)'.*?<\\/tr>/s", $result['body'], $rows);

		return array_combine(array_map('intval', $rows[1]), array_map('strip_tags', $rows[0]));
	}

	/**
	 * Submits a data item action of a report.
	 */
	function reportit_e2e_item_action(string $user, int $report, string $action, array $fields): array {
		return reportit_e2e_client($user)->post('/plugins/reportit/reportit.php?action=report_edit&tab=items&id=' . $report, $fields + [
			'action'     => 'actions',
			'tab'        => 'items',
			'id'         => (string) $report,
			'drp_action' => $action,
		]);
	}

	/**
	 * Runs a report with the plugin's poller script, as Cacti does.
	 */
	function reportit_e2e_run(int $report, string $options = ''): string {
		return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -q ' . escapeshellarg(reportit_e2e_config()['cacti'] . '/plugins/reportit/poller_reportit.php') . ' --report-id=' . $report . $options . ' 2>&1');
	}

	it('offers the owner the data sources of the devices they may view', function () {
		$rows = reportit_e2e_item_list('e2e_reportit_owner', $this->report);

		expect(array_keys($rows))->toEqualCanonicalizing([990201, 990203])
			->and($rows[990201])->toContain('e2e-open-source');
	});

	it('keeps an item on another device in the list without its name', function () {
		reportit_e2e_add_items($this->report, [990201, 990202]);
		reportit_e2e_exec("UPDATE plugin_reportit_reports SET data_source_filter = 'e2e-open' WHERE id = ?", [$this->report]);

		$rows = reportit_e2e_item_list('e2e_reportit_owner', $this->report);

		expect(array_keys($rows))->toEqualCanonicalizing([990201, 990202])
			->and($rows[990202])->toContain('Restricted')->toContain('Included, but not used')->not->toContain('e2e-closed')
			->and($rows[990201])->toContain('Included in Report')
			->and(reportit_e2e_item_list('e2e_reportit_owner', $this->report, 'e2e-closed'))->toBe([]);

		$edit    = reportit_e2e_client('e2e_reportit_owner')->request('GET', '/plugins/reportit/reportit.php?action=rrdlist_edit&tab=items&id=990202&report_id=' . $this->report);
		$confirm = reportit_e2e_item_action('e2e_reportit_owner', $this->report, '1', ['chk_990202' => 'on']);

		expect($edit['body'])->toContain('Restricted')->not->toContain('e2e-closed')
			->and($confirm['body'])->toContain('Data Source: Restricted')->not->toContain('e2e-closed');

		reportit_e2e_item_action('e2e_reportit_owner', $this->report, '1', ['selected_items' => serialize(['990202'])]);

		expect(reportit_e2e_items($this->report))->toBe([990201]);
	});

	it('adds only the data sources the owner may view', function () {
		reportit_e2e_item_action('e2e_reportit_owner', $this->report, '3', ['selected_items' => serialize(['990202'])]);

		expect(reportit_e2e_items($this->report))->toBe([]);

		reportit_e2e_item_action('e2e_reportit_owner', $this->report, '3', ['selected_items' => serialize(['990201', '990202'])]);

		expect(reportit_e2e_items($this->report))->toBe([990201]);
	});

	it('lets a report manager see every name in the report of another user, and add what the owner may view', function () {
		reportit_e2e_add_items($this->report, [990202]);

		$rows = reportit_e2e_item_list('e2e_reportit_admin', $this->report);

		expect(array_keys($rows))->toEqualCanonicalizing([990201, 990202, 990203])
			->and($rows[990202])->toContain('e2e-closed-source')->toContain('Included, but not used');

		reportit_e2e_exec('DELETE FROM plugin_reportit_data_items WHERE report_id = ?', [$this->report]);
		reportit_e2e_item_action('e2e_reportit_admin', $this->report, '3', ['selected_items' => serialize(['990201', '990202'])]);

		expect(reportit_e2e_items($this->report))->toBe([990201]);
	});

	it('limits a report manager to the devices they may view themselves', function () {
		reportit_e2e_limit_devices($this->admin, [990203]);

		expect(array_keys(reportit_e2e_item_list('e2e_reportit_admin', $this->report)))->toBe([990203]);

		reportit_e2e_item_action('e2e_reportit_admin', $this->report, '3', ['selected_items' => serialize(['990201', '990203'])]);

		expect(reportit_e2e_items($this->report))->toBe([990203]);
	});

	it('uses the graph permissions of the owner for an automatic list', function (bool $managed, string $setting, array $expected) {
		if ($managed) {
			reportit_e2e_limit_devices($this->admin, [990201, 990203]);
			reportit_e2e_exec('UPDATE plugin_reportit_reports SET user_id = ? WHERE id = ?', [$this->admin, $this->report]);
		}

		reportit_e2e_exec("UPDATE plugin_reportit_reports SET autorrdlist = 'on', graph_permission = ? WHERE id = ?", [$setting, $this->report]);

		$output = reportit_e2e_run($this->report);

		expect(reportit_e2e_items($this->report))->toBe($expected, $output);
	})->with([
		'an owner'                                    => [false, 'on', [990201, 990203]],
		'an owner who turned the setting off'         => [false, '', [990201, 990203]],
		'a report manager'                            => [true, 'on', [990201, 990203]],
		'a report manager who turned the setting off' => [true, '', [990201, 990202, 990203]],
	]);

	it('turns the graph permissions of a report off only when a report manager does and owns it', function (string $user, string $owner, string $expected) {
		$result = reportit_e2e_client($user)->post('/plugins/reportit/reportit.php', [
			'action'      => 'save',
			'tab'         => 'general',
			'id'          => (string) $this->report,
			'template_id' => (string) $this->template,
			'name'        => 'e2e-reportit-devices',
			'owner'       => (string) $this->{$owner},
			'sliding'     => 'on',
			'start_date'  => '2026-01-01',
			'end_date'    => '2026-01-02',
			'sched_type'  => '1',
			'start_at'    => '2026-01-01 00:00',
			'recur_every' => '1',
			'run_limit'   => '0',
		]);

		$report = reportit_e2e_rows('SELECT user_id, graph_permission FROM plugin_reportit_reports WHERE id = ?', [$this->report])[0];

		expect($result['status'])->toBe(302)
			->and((int) $report['user_id'])->toBe($this->{$owner})
			->and($report['graph_permission'])->toBe($expected);
	})->with([
		'the owner'                              => ['e2e_reportit_owner', 'owner', 'on'],
		'a report manager, for the owner'        => ['e2e_reportit_admin', 'owner', 'on'],
		'a report manager who becomes the owner' => ['e2e_reportit_admin', 'admin', ''],
	]);

	it('shows whether the graph permissions of a report are on', function (string $setting, bool $checked) {
		reportit_e2e_exec('UPDATE plugin_reportit_reports SET user_id = ?, graph_permission = ? WHERE id = ?', [$this->admin, $setting, $this->report]);

		$body = reportit_e2e_client('e2e_reportit_admin')->request('GET', '/plugins/reportit/reportit.php?action=report_edit&tab=general&id=' . $this->report)['body'];

		expect(preg_match('/<input[^>]*id=["\']graph_permission["\'][^>]*>/', $body, $box))->toBe(1)
			->and(preg_match('/\schecked/', $box[0]))->toBe((int) $checked);
	})->with(['on' => ['on', true], 'off' => ['', false]]);

	it('turns the graph permissions on when a report manager takes ownership', function () {
		reportit_e2e_exec("UPDATE plugin_reportit_reports SET graph_permission = '' WHERE id = ?", [$this->report]);

		reportit_e2e_client('e2e_reportit_admin')->post('/plugins/reportit/reportit.php', [
			'action'         => 'actions',
			'tab'            => 'general',
			'drp_action'     => '6',
			'selected_items' => serialize([(string) $this->report]),
		]);

		$report = reportit_e2e_rows('SELECT user_id, graph_permission FROM plugin_reportit_reports WHERE id = ?', [$this->report])[0];

		expect((int) $report['user_id'])->toBe($this->admin)
			->and($report['graph_permission'])->toBe('on');
	});

	/**
	 * Adds a data source without a device, and a graph that shows it.
	 *
	 * @return int The id of the data source, which is also the id of the graph.
	 */
	function reportit_e2e_make_deviceless_graph(): int {
		$id = 990204;

		reportit_e2e_exec('INSERT INTO data_local (id, data_template_id, host_id) VALUES (?, ?, 0)', [$id, REPORTIT_E2E_DATA_TEMPLATE]);
		reportit_e2e_exec("INSERT INTO data_template_data (local_data_id, data_template_id, name, name_cache) VALUES (?, ?, 'e2e', 'e2e-deviceless')", [$id, REPORTIT_E2E_DATA_TEMPLATE]);
		reportit_e2e_exec("INSERT INTO data_template_rrd (id, local_data_id, data_template_id, data_source_name) VALUES (?, ?, ?, 'rit_e2e_out')", [$id, $id, REPORTIT_E2E_DATA_TEMPLATE]);
		reportit_e2e_exec('INSERT INTO graph_local (id, graph_template_id, host_id) VALUES (?, 990205, 0)', [$id]);
		reportit_e2e_exec("INSERT INTO graph_templates_graph (local_graph_id, graph_template_id, title, title_cache) VALUES (?, 990205, 'e2e', 'e2e')", [$id]);
		reportit_e2e_exec('INSERT INTO graph_templates_item (local_graph_id, graph_template_id, task_item_id) VALUES (?, 990205, ?)', [$id, $id]);

		return $id;
	}

	it('uses a data source without a device when Cacti shows its graph to the user', function (int $method) {
		$id    = reportit_e2e_make_deviceless_graph();
		$shown = [];

		reportit_e2e_exec("REPLACE INTO settings (name, value) VALUES ('graph_auth_method', ?)", [$method]);

		// the default policies for graphs, devices and graph templates, then the exceptions as type => item
		foreach ([
			'an exception for a device'               => [[1, 1, 1], [3 => 990202]],
			'only the listed devices'                 => [[1, 2, 1], [3 => 990201]],
			'an exception for the graph'              => [[1, 1, 1], [1 => $id]],
			'exceptions for the graph and a device'   => [[1, 1, 1], [1 => $id, 3 => 990202]],
			'exceptions of every type'                => [[1, 1, 1], [1 => $id, 3 => 990202, 4 => 990205]],
			'nothing'                                 => [[2, 2, 2], []],
			'only the listed graph'                   => [[2, 2, 2], [1 => $id]],
			'only the listed device'                  => [[2, 2, 2], [3 => 990201]],
			'only the listed graph template'          => [[2, 2, 2], [4 => 990205]],
			'only the listed device and its template' => [[2, 2, 2], [3 => 990201, 4 => 990205]],
		] as $case => [$policies, $exceptions]) {
			reportit_e2e_exec('UPDATE user_auth SET policy_graphs = ?, policy_hosts = ?, policy_graph_templates = ? WHERE id = ?', [...$policies, $this->owner]);
			reportit_e2e_exec('DELETE FROM user_auth_perms WHERE user_id = ?', [$this->owner]);

			foreach ($exceptions as $type => $item) {
				reportit_e2e_exec('INSERT INTO user_auth_perms (user_id, item_id, type) VALUES (?, ?, ?)', [$this->owner, $item, $type]);
			}

			$run = reportit_e2e_cli(['user' => $this->owner, 'graphs' => [$id], 'data_sources' => [$id]]);

			expect($run['json'])->toBeArray($run['output'])
				->and($run['json']['data_sources'])->toBe($run['json']['graphs'], $case);

			$shown[$case] = $run['json']['graphs'] === [$id];
		}

		// both outcomes have to occur
		expect($shown['an exception for a device'])->toBeTrue()
			->and($shown['nothing'])->toBeFalse();
	})->with(['permissive' => 1, 'restrictive' => 2, 'device based' => 3, 'graph template based' => 4]);

	it('uses a data source without a device or a graph for a user who may view every graph', function () {
		reportit_e2e_exec('INSERT INTO data_local (id, data_template_id, host_id) VALUES (990204, ?, 0)', [REPORTIT_E2E_DATA_TEMPLATE]);
		reportit_e2e_exec('UPDATE user_auth SET policy_graphs = 1 WHERE id = ?', [$this->owner]);

		$args = ['user' => $this->owner, 'graphs' => [990204], 'data_sources' => [990201, 990202, 990204]];

		expect(reportit_e2e_cli($args)['json']['data_sources'])->toContain(990204);

		reportit_e2e_limit_devices($this->owner, [990201]);

		expect(reportit_e2e_cli($args)['json']['data_sources'])->toBe([990201]);
	});

	it('lists a data source without a device in the data items of a report', function () {
		$id = reportit_e2e_make_deviceless_graph();

		reportit_e2e_exec('INSERT INTO user_auth_perms (user_id, item_id, type) VALUES (?, ?, 1)', [$this->owner, $id]);

		expect(reportit_e2e_item_list('e2e_reportit_owner', $this->report))->toHaveKey($id);

		reportit_e2e_add_items($this->report, [$id]);

		expect(reportit_e2e_item_list('e2e_reportit_owner', $this->report)[$id])->toContain('e2e-deviceless')->toContain('Included in Report');

		reportit_e2e_item_action('e2e_reportit_owner', $this->report, '1', ['selected_items' => serialize([(string) $id])]);

		expect(reportit_e2e_items($this->report))->toBe([]);
	});

	it('runs a report with a data source without a device for an owner with a device exception', function () {
		$id = reportit_e2e_make_deviceless_graph();

		reportit_e2e_limit_devices($this->owner, null);
		reportit_e2e_exec('INSERT INTO user_auth_perms (user_id, item_id, type) VALUES (?, 990202, 3)', [$this->owner]);
		reportit_e2e_exec("UPDATE plugin_reportit_reports SET autorrdlist = 'on' WHERE id = ?", [$this->report]);

		reportit_e2e_run($this->report);

		expect(reportit_e2e_items($this->report))->toContain($id)
			->and(array_map('intval', array_column(reportit_e2e_rows('SELECT id FROM plugin_reportit_results_' . $this->report), 'id')))->toContain($id);
	});

	it('leaves items on other devices out of a run and keeps them in the report', function () {
		reportit_e2e_add_items($this->report, [990201, 990202, 990203]);

		$output = reportit_e2e_run($this->report);
		$rows   = reportit_e2e_rows('SELECT id FROM plugin_reportit_results_' . $this->report . ' ORDER BY id');

		expect(array_map('intval', array_column($rows, 'id')))->toBe([990201, 990203], $output)
			->and(reportit_e2e_items($this->report))->toBe([990201, 990202, 990203])
			->and((string) file_get_contents(reportit_e2e_config()['cacti'] . '/log/cacti.log'))->toContain('Report ' . $this->report . ' does not use 1 of its data items');
	});

	/**
	 * Reads the results of a report in every way it offers.
	 *
	 * @return array<string, string> The pages and files.
	 */
	function reportit_e2e_read_results(string $user, int $report): array {
		$client = reportit_e2e_client($user);
		$view   = '/plugins/reportit/view.php?id=' . $report;
		$read   = [
			'table'    => $client->request('GET', $view . '&action=show_report&graph_mode=&subhead=on')['body'],
			'graphs'   => $client->request('GET', $view . '&action=show_report&graph_mode=on')['body'],
			'filtered' => strip_tags($client->request('GET', $view . '&action=show_report&graph_mode=&filter=e2e')['body']),
		];

		$client->request('GET', $view . '&action=show_report&clear=1');

		foreach (['CSV', 'XML', 'SML'] as $format) {
			$read[$format] = $client->request('GET', $view . '&action=actions&drp_action=' . $format)['body'];
		}

		// the default CSV format has a decimal comma
		$read['CSV'] = str_replace(',', '.', $read['CSV']);

		return $read;
	}

	/**
	 * Checks which data sources every view and export of a report shows.
	 *
	 * @param int[] $shown The ids of the data sources, of 990201 and 990202.
	 */
	function reportit_e2e_expect_results(string $user, int $report, array $shown): void {
		foreach (reportit_e2e_read_results($user, $report) as $where => $body) {
			foreach ([990201 => ['e2e-open-source', '41.25'], 990202 => ['e2e-closed-source', '73.75']] as $id => $texts) {
				foreach ($texts as $text) {
					expect(str_contains($body, $text))->toBe(in_array($id, $shown, true), "$text in $where for $user");
				}
			}
		}
	}

	it('shows and exports only the results on devices the owner may view now', function (?array $devices, array $shown) {
		reportit_e2e_add_items($this->report, [990201, 990202]);
		reportit_e2e_make_results($this->report, $this->template, [990201 => 41.25, 990202 => 73.75]);
		reportit_e2e_limit_devices($this->owner, $devices);

		// the same data sources in another report add no rows to this one
		reportit_e2e_add_items(reportit_e2e_make_report('e2e-reportit-shared', $this->owner, $this->template), [990201, 990202]);

		reportit_e2e_expect_results('e2e_reportit_owner', $this->report, $shown);
		reportit_e2e_expect_results('e2e_reportit_admin', $this->report, $shown);

		$body = reportit_e2e_client('e2e_reportit_owner')->request('GET', '/plugins/reportit/view.php?action=show_report&graph_mode=&id=' . $this->report)['body'];

		expect((int) reportit_e2e_cell('SELECT COUNT(*) FROM plugin_reportit_results_' . $this->report))->toBe(2)
			->and(preg_match('/All 2 |1 to 2 of 2/', $body))->toBe(count($shown) === 2 ? 1 : 0);
	})->with([
		'every device' => [null, [990201, 990202]],
		'one of them'  => [[990201], [990201]],
		'none of them' => [[990203], []],
	]);

	it('shows the results on every device when a report manager turned the graph permissions of their own report off', function () {
		reportit_e2e_add_items($this->report, [990201, 990202]);
		reportit_e2e_make_results($this->report, $this->template, [990201 => 41.25, 990202 => 73.75]);
		reportit_e2e_limit_devices($this->admin, [990201]);
		reportit_e2e_exec("UPDATE plugin_reportit_reports SET user_id = ?, graph_permission = '', public = 'on' WHERE id = ?", [$this->admin, $this->report]);

		reportit_e2e_expect_results('e2e_reportit_owner', $this->report, [990201, 990202]);
	});

	it('keeps the results and their time when the owner may view no device of the report, and shows them again with the permission', function () {
		reportit_e2e_add_items($this->report, [990202]);
		reportit_e2e_make_results($this->report, $this->template, [990202 => 73.75]);

		$output = reportit_e2e_run($this->report);
		$report = reportit_e2e_rows('SELECT state, last_started, last_runtime FROM plugin_reportit_reports WHERE id = ?', [$this->report])[0];

		expect((int) $report['state'])->toBe(0, $output)
			->and($report['last_started'])->toBe('2026-01-03 06:00:00')
			->and((float) $report['last_runtime'])->toBe(77.0)
			->and(reportit_e2e_items($this->report))->toBe([990202]);

		reportit_e2e_expect_results('e2e_reportit_owner', $this->report, []);
		reportit_e2e_limit_devices($this->owner, [990201, 990202]);
		reportit_e2e_expect_results('e2e_reportit_owner', $this->report, [990202]);
	});

	it('does not run a report whose owner was deleted, says so in the log and runs it for its new owner', function () {
		reportit_e2e_add_items($this->report, [990201]);
		reportit_e2e_make_results($this->report, $this->template, [990201 => 41.25]);
		reportit_e2e_exec('UPDATE plugin_reportit_reports SET user_id = 990299 WHERE id = ?', [$this->report]);

		$output = reportit_e2e_run($this->report);
		$log    = (string) file_get_contents(reportit_e2e_config()['cacti'] . '/log/cacti.log');
		$report = reportit_e2e_rows('SELECT state, last_started, last_runtime FROM plugin_reportit_reports WHERE id = ?', [$this->report])[0];

		expect($log)->toContain('NOTE: Report ' . $this->report . ' was not run or sent, because its owner, the user with the id 990299, was deleted. A report manager has to take ownership of it or give it another owner.')
			->and((int) $report['state'])->toBe(0, $output)
			->and($report['last_started'])->toBe('2026-01-03 06:00:00')
			->and((float) $report['last_runtime'])->toBe(77.0)
			->and(reportit_e2e_items($this->report))->toBe([990201])
			->and((int) reportit_e2e_cell("SELECT COUNT(*) FROM processes WHERE tasktype = 'reportit' AND taskid = ?", [$this->report]))->toBe(0);

		reportit_e2e_expect_results('e2e_reportit_admin', $this->report, []);

		reportit_e2e_client('e2e_reportit_admin')->post('/plugins/reportit/reportit.php', [
			'action'         => 'actions',
			'tab'            => 'general',
			'drp_action'     => '6',
			'selected_items' => serialize([(string) $this->report]),
		]);

		reportit_e2e_expect_results('e2e_reportit_admin', $this->report, [990201]);
		reportit_e2e_run($this->report);

		expect(reportit_e2e_cell('SELECT last_started FROM plugin_reportit_reports WHERE id = ?', [$this->report]))->not->toBe('2026-01-03 06:00:00');
	});

	it('checks the devices of the owner again before a report is sent again', function (array $devices, array $sent) {
		reportit_e2e_add_items($this->report, [990201, 990202]);
		reportit_e2e_make_results($this->report, $this->template, [990201 => 41.25, 990202 => 73.75]);
		reportit_e2e_exec("UPDATE plugin_reportit_reports SET email_format = 'XML', retry_count = 1, retry_time = 0 WHERE id = ?", [$this->report]);

		// without recipients the report is only written to the report log
		reportit_e2e_exec("INSERT INTO reports_queued (name, source, source_id, notification, requested_by) VALUES ('e2e-reportit', 'reportit', ?, '', 'e2e')", [$this->report]);
		reportit_e2e_limit_devices($this->owner, $devices);

		$queue  = (int) reportit_e2e_cell("SELECT MAX(id) FROM reports_queued WHERE name = 'e2e-reportit'");
		$output = reportit_e2e_run($this->report, ' --queue-id=' . $queue . ' --retry=' . strtotime('2026-01-03 06:00:00'));
		$rows   = reportit_e2e_rows("SELECT report_raw_data, report_attachments FROM reports_log WHERE name = 'e2e-reportit'");
		$report = reportit_e2e_rows('SELECT retry_count, retry_time FROM plugin_reportit_reports WHERE id = ?', [$this->report])[0];

		expect($rows)->toHaveCount(count($sent) ? 1 : 0, $output)
			->and((int) $report['retry_time'])->toBe(0);

		if (!count($sent)) {
			expect((int) $report['retry_count'])->toBe(0)
				->and((string) file_get_contents(reportit_e2e_config()['cacti'] . '/log/cacti.log'))->toContain('NOTE: ReportIt Report ' . $this->report . ' was not sent');
		}

		foreach ($rows as $row) {
			$text = $row['report_raw_data'] . base64_decode($row['report_attachments'], true);

			expect(substr_count($text, 'e2e-open-source') > 1)->toBe(in_array(990201, $sent, true))
				->and(substr_count($text, 'e2e-closed-source') > 1)->toBe(in_array(990202, $sent, true))
				->and(str_contains($text, '73.75'))->toBe(in_array(990202, $sent, true));
		}
	})->with([
		'both devices' => [[990201, 990202], [990201, 990202]],
		'one of them'  => [[990201], [990201]],
		'none of them' => [[990203], []],
	]);

	it('copies the settings of the chosen item, whatever its name and subhead hold', function () {
		reportit_e2e_add_items($this->report, [990201, 990203]);
		reportit_e2e_exec("UPDATE data_template_data SET name_cache = 'Bob\\'s \"link\"' WHERE local_data_id = 990201");
		reportit_e2e_exec("UPDATE plugin_reportit_data_items SET description = 'it\\'s <b>bold</b>', start_day = 'Tuesday', end_day = 'Friday', start_time = '08:00:00', end_time = '17:00:00', timezone = 'GMT+1' WHERE id = 990201 AND report_id = ?", [$this->report]);

		$page = reportit_e2e_item_action('e2e_reportit_owner', $this->report, '2', ['chk_990201' => 'on']);

		// post the fields as a browser reads them from the page
		preg_match_all("/<input type='hidden' name='([^']*)' value='([^']*)'>/", $page['body'], $inputs);

		expect($page['body'])->toContain(htmlspecialchars('Bob\'s "link"', ENT_QUOTES | ENT_HTML5))->not->toContain('<b>bold</b>');

		reportit_e2e_item_action('e2e_reportit_owner', $this->report, '2', array_map('html_entity_decode', array_combine($inputs[1], $inputs[2])));

		expect(reportit_e2e_rows('SELECT start_day, end_day, start_time, end_time, timezone FROM plugin_reportit_data_items WHERE report_id = ? AND id = 990203', [$this->report])[0])
			->toBe(['start_day' => 'Tuesday', 'end_day' => 'Friday', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'timezone' => 'GMT+1']);
	});

	it('shows stored working days and time zones as text', function () {
		$values = ['start_day' => 'a<i>1', 'end_day' => "b'<i>2", 'timezone' => "c'<i>3"];

		reportit_e2e_add_items($this->report, [990201]);
		reportit_e2e_exec('UPDATE plugin_reportit_data_items SET start_day = ?, end_day = ?, timezone = ? WHERE report_id = ?', [...array_values($values), $this->report]);
		reportit_e2e_make_results($this->report, $this->template, [990201 => 5]);

		$client = reportit_e2e_client('e2e_reportit_owner');
		$pages  = [
			'the data items'    => $client->request('GET', '/plugins/reportit/reportit.php?action=report_edit&tab=items&associated=true&filter=&id=' . $this->report)['body'],
			'the copy settings' => reportit_e2e_item_action('e2e_reportit_owner', $this->report, '2', ['chk_990201' => 'on'])['body'],
			'the graph view'    => $client->request('GET', '/plugins/reportit/view.php?action=show_report&graph_mode=on&id=' . $this->report)['body'],
		];

		foreach ($pages as $page => $body) {
			expect(substr_count($body, '<i>'))->toBe(0, $page);

			foreach ($values as $value) {
				expect(str_contains(html_entity_decode($body, ENT_QUOTES | ENT_HTML5), $value))->toBeTrue("$value on $page");
			}
		}
	});

	it('copies nothing from an item the report does not have', function () {
		reportit_e2e_add_items($this->report, [990201]);

		$page = reportit_e2e_item_action('e2e_reportit_owner', $this->report, '2', ['chk_990203' => 'on']);

		reportit_e2e_item_action('e2e_reportit_owner', $this->report, '2', ['selected_items' => serialize(['990203']), 'reference_item' => '990203']);

		expect($page['body'])->toContain('is not part of the Report')->not->toContain("value='Continue'")
			->and(reportit_e2e_rows('SELECT start_day, end_day FROM plugin_reportit_data_items WHERE report_id = ?', [$this->report])[0])->toBe(['start_day' => 'Monday', 'end_day' => 'Sunday']);
	});

	it('saves the settings of an item the report has and of no other', function (int $item, array $expected) {
		reportit_e2e_add_items($this->report, [990201]);

		reportit_e2e_client('e2e_reportit_owner')->post('/plugins/reportit/reportit.php', [
			'action'                 => 'save',
			'tab'                    => 'items',
			'save_component_rrdlist' => '1',
			'id'                     => (string) $item,
			'report_id'              => (string) $this->report,
			'start_day'              => '1',
			'end_day'                => '6',
			'start_time'             => '0',
			'end_time'               => '0',
			'subhead'                => '',
		]);

		expect(array_column(reportit_e2e_rows('SELECT id, start_day FROM plugin_reportit_data_items WHERE report_id = ?', [$this->report]), 'start_day', 'id'))->toBe($expected);
	})->with([
		'an item of the report' => [990201, [990201 => 'Tuesday']],
		'another data source'   => [990202, [990201 => 'Monday']],
	]);

	it('lists only the public reports and the user\'s own in the report viewer', function (string $type, bool $public, bool $own) {
		$others = reportit_e2e_make_report('e2e-reportit-others', $this->admin, $this->template);
		$shared = reportit_e2e_make_report('e2e-reportit-shared', $this->admin, $this->template);

		reportit_e2e_exec("UPDATE plugin_reportit_reports SET last_started = NOW(), start_date = '2026-01-01', end_date = '2026-01-01' WHERE id IN (?, ?, ?)", [$this->report, $others, $shared]);
		reportit_e2e_exec("UPDATE plugin_reportit_reports SET public = 'on' WHERE id = ?", [$shared]);

		$body = reportit_e2e_client('e2e_reportit_owner')->request('GET', '/plugins/reportit/view.php?type=' . $type)['body'];

		reportit_e2e_client('e2e_reportit_owner')->request('GET', '/plugins/reportit/view.php?clear=1');

		expect($body)->not->toContain('e2e-reportit-others')
			->and(str_contains($body, 'e2e-reportit-shared'))->toBe($public)
			->and(str_contains($body, 'e2e-reportit-devices'))->toBe($own);
	})->with([
		'public reports' => ['-1', true, false],
		'my reports'     => ['0', false, true],
		'another value'  => ['5', false, true],
	]);

	it('offers a user as the owner of a report through an enabled group only', function (string $enabled, bool $offered) {
		reportit_e2e_exec("INSERT INTO user_auth (username, realm) VALUES ('e2e_reportit_member', 0)");
		reportit_e2e_exec("INSERT INTO user_auth_group (name, description, enabled) VALUES ('e2e-reportit', 'e2e', ?)", [$enabled]);

		$member = (int) reportit_e2e_cell("SELECT id FROM user_auth WHERE username = 'e2e_reportit_member'");
		$group  = (int) reportit_e2e_cell("SELECT MAX(id) FROM user_auth_group WHERE name = 'e2e-reportit'");

		reportit_e2e_exec('INSERT INTO user_auth_group_members (group_id, user_id) VALUES (?, ?)', [$group, $member]);
		reportit_e2e_exec('INSERT INTO user_auth_group_realm (group_id, realm_id) VALUES (?, ?)', [$group, reportit_e2e_realm('reportit.php')]);

		$body = reportit_e2e_client('e2e_reportit_admin')->request('GET', '/plugins/reportit/reportit.php?action=report_edit&tab=general&id=' . $this->report)['body'];

		reportit_e2e_exec('DELETE FROM user_auth WHERE id = ?', [$member]);
		reportit_e2e_exec('DELETE FROM user_auth_group_members WHERE user_id = ?', [$member]);

		expect($body)->toContain('e2e_reportit_owner')
			->and(str_contains($body, 'e2e_reportit_member'))->toBe($offered);
	})->with([
		'an enabled group' => ['on', true],
		'a disabled group' => ['', false],
	]);

	it('counts the realms of enabled groups only', function (string $enabled, bool $allowed) {
		$theirs = reportit_e2e_make_report('e2e-reportit-theirs', $this->admin, $this->template);

		reportit_e2e_exec("INSERT INTO user_auth_group (name, description, enabled) VALUES ('e2e-reportit', 'e2e', ?)", [$enabled]);

		$group = (int) reportit_e2e_cell("SELECT MAX(id) FROM user_auth_group WHERE name = 'e2e-reportit'");

		reportit_e2e_exec('INSERT INTO user_auth_group_members (group_id, user_id) VALUES (?, ?)', [$group, $this->owner]);
		reportit_e2e_exec('INSERT INTO user_auth_group_realm (group_id, realm_id) VALUES (?, ?)', [$group, reportit_e2e_realm('templates.php')]);

		$body = reportit_e2e_client('e2e_reportit_owner')->request('GET', '/plugins/reportit/reportit.php?action=report_edit&id=' . $theirs)['body'];

		expect(str_contains($body, 'Permission denied'))->toBe(!$allowed);
	})->with([
		'an enabled group' => ['on', true],
		'a disabled group' => ['', false],
	]);
});

describe('data source helpers against the database', function () {
	it('returns the data sources that are not selected', function () {
		$template = reportit_e2e_make_template('e2e-reportit-helpers', $this->sources);

		$run = reportit_e2e_cli([
			'data_template_id' => REPORTIT_E2E_DATA_TEMPLATE,
			'template_id'      => $template,
			'used_ids'         => [(string) $this->sources['rit_e2e_in']],
			'names'            => ['rit_e2e_out'],
		]);

		expect($run['json']['unused'])->toBe([['id' => $this->sources['rit_e2e_out'], 'data_source_name' => 'rit_e2e_out']], $run['output']);
		expect($run['json']['measurands'])->toBe(['e2eavg']);
	});

	it('treats a used id that looks like SQL as a value', function () {
		$template = reportit_e2e_make_template('e2e-reportit-helpers', $this->sources);
		$payload  = $this->sources['rit_e2e_in'] . ') OR (1=1';

		$run = reportit_e2e_cli([
			'data_template_id' => REPORTIT_E2E_DATA_TEMPLATE,
			'template_id'      => $template,
			'used_ids'         => [$payload],
			'names'            => [],
		]);

		// The bound value only ever excludes the one data source it starts with.
		expect(array_column($run['json']['unused'], 'data_source_name'))->toBe(['rit_e2e_out'], $run['output']);
	});

	it('matches a data source name with quotes literally', function () {
		$template = reportit_e2e_make_template('e2e-reportit-helpers', $this->sources, "|in'out|*8");

		$run = reportit_e2e_cli([
			'data_template_id' => REPORTIT_E2E_DATA_TEMPLATE,
			'template_id'      => $template,
			'used_ids'         => [],
			'names'            => ["in'out", "x' OR '1'='1"],
		]);

		expect($run['json']['measurands'])->toBe(['e2eavg'], $run['output']);

		$run = reportit_e2e_cli([
			'data_template_id' => REPORTIT_E2E_DATA_TEMPLATE,
			'template_id'      => $template,
			'used_ids'         => [],
			'names'            => ["x' OR '1'='1"],
		]);

		expect($run['json']['measurands'])->toBe([], $run['output']);
	});
});

describe('saving a report template', function () {
	it('saves a template when every used data source stays selected', function () {
		$template = reportit_e2e_make_template('e2e-reportit-save', $this->sources);

		$result = reportit_e2e_client('e2e_reportit_admin')->post('/plugins/reportit/templates.php?action=template_edit&id=' . $template, reportit_e2e_template_form($template, 'e2e-reportit-saved', $this->sources));

		expect($result['status'])->toBe(302);
		expect(reportit_e2e_cell('SELECT name FROM plugin_reportit_templates WHERE id = ?', [$template]))->toBe('e2e-reportit-saved');
	});

	it('removes the items of an unselected data source that no measurand uses', function () {
		$template = reportit_e2e_make_template('e2e-reportit-save', $this->sources, '|rit_e2e_in|*8');
		$fields   = reportit_e2e_template_form($template, 'e2e-reportit-saved', ['rit_e2e_in' => $this->sources['rit_e2e_in']]);

		$result = reportit_e2e_client('e2e_reportit_admin')->post('/plugins/reportit/templates.php?action=template_edit&id=' . $template, $fields);

		expect($result['status'])->toBe(302);
		expect(reportit_e2e_cell('SELECT name FROM plugin_reportit_templates WHERE id = ?', [$template]))->toBe('e2e-reportit-saved');
		expect(array_map('intval', array_column(reportit_e2e_rows('SELECT id FROM plugin_reportit_data_source_items WHERE template_id = ?', [$template]), 'id')))->toBe([$this->sources['rit_e2e_in']]);
	});

	it('reports an unselected data source that a measurand formula uses', function () {
		$template = reportit_e2e_make_template('e2e-reportit-save', $this->sources);
		$fields   = reportit_e2e_template_form($template, 'e2e-reportit-flagged', ['rit_e2e_in' => $this->sources['rit_e2e_in']]);
		$client   = reportit_e2e_client('e2e_reportit_admin');

		$result = $client->post('/plugins/reportit/templates.php?action=template_edit&id=' . $template, $fields);

		expect($result['status'])->toBe(302);

		// The message is queued in the session and shown by the next page.
		$next = $client->request('GET', '/plugins/reportit/templates.php?action=template_edit&tab=general&id=' . $template);

		expect($next['body'])->toContain('Unselected data source items are still in use');
	});

	it('does not report an unselected data source that no measurand uses', function () {
		$template = reportit_e2e_make_template('e2e-reportit-save', $this->sources, '|rit_e2e_in|*8');
		$fields   = reportit_e2e_template_form($template, 'e2e-reportit-clean', ['rit_e2e_in' => $this->sources['rit_e2e_in']]);
		$client   = reportit_e2e_client('e2e_reportit_admin');

		$client->post('/plugins/reportit/templates.php?action=template_edit&id=' . $template, $fields);

		$next = $client->request('GET', '/plugins/reportit/templates.php?action=template_edit&tab=general&id=' . $template);

		expect($next['body'])->not->toContain('Unselected data source items are still in use');
	});

	it('stops on a data source key that is not a number', function () {
		$template = reportit_e2e_make_template('e2e-reportit-save', $this->sources);
		$fields   = reportit_e2e_template_form($template, 'e2e-reportit-injected', $this->sources);

		$fields['ds_enabled__' . $this->sources['rit_e2e_in'] . ') OR (1=1'] = 'on';

		$result = reportit_e2e_client('e2e_reportit_admin')->post('/plugins/reportit/templates.php?action=template_edit&id=' . $template, $fields);

		expect($result['body'])->toContain('Validation error for variable');
		expect(reportit_e2e_cell('SELECT name FROM plugin_reportit_templates WHERE id = ?', [$template]))->toBe('e2e-reportit-save');
		expect((int) reportit_e2e_cell('SELECT COUNT(*) FROM plugin_reportit_data_source_items WHERE template_id = ?', [$template]))->toBe(2);
	});

	it('refuses the save to a user without the template realm', function () {
		$template = reportit_e2e_make_template('e2e-reportit-save', $this->sources);

		$result = reportit_e2e_client('e2e_reportit_console')->post('/plugins/reportit/templates.php?action=template_edit&id=' . $template, reportit_e2e_template_form($template, 'e2e-reportit-denied', $this->sources));

		expect($result['body'])->not->toContain('e2e-reportit-denied');
		expect(reportit_e2e_cell('SELECT name FROM plugin_reportit_templates WHERE id = ?', [$template]))->toBe('e2e-reportit-save');
	});
});

describe('the confirmation pages', function () {
	it('escapes a template name on the template delete page', function () {
		$template = reportit_e2e_make_template('e2e-reportit-<b id=tpl-x>name</b>', $this->sources);

		$result = reportit_e2e_client('e2e_reportit_admin')->post('/plugins/reportit/templates.php', [
			'action'            => 'actions',
			'tab'               => 'general',
			'drp_action'        => '1',
			'chk_' . $template  => 'on',
		]);

		expect($result['body'])->toContain('e2e-reportit-&lt;b id=tpl-x&gt;name&lt;/b&gt;')
			->not->toContain('<b id=tpl-x>');
	});

	it('escapes variable names', function () {
		$template = reportit_e2e_make_template('e2e-reportit-names', $this->sources);

		reportit_e2e_exec('INSERT INTO plugin_reportit_variables (template_id, name, abbreviation) VALUES (?, ?, ?)', [$template, 'e2e-reportit-<s id=var-x>v</s>', 'e2evar']);

		$variable = (int) reportit_e2e_cell('SELECT MAX(id) FROM plugin_reportit_variables WHERE template_id = ?', [$template]);

		$result = reportit_e2e_client('e2e_reportit_admin')->post('/plugins/reportit/templates.php', [
			'action'            => 'actions',
			'tab'               => 'variables',
			'id'                => (string) $template,
			'drp_action'        => '1',
			'chk_' . $variable  => 'on',
		]);

		expect($result['body'])->toContain('e2e-reportit-&lt;s id=var-x&gt;v&lt;/s&gt;')
			->not->toContain('<s id=var-x>');
	});

	it('stops on a drp_action that is not a number instead of echoing it', function () {
		$template = reportit_e2e_make_template('e2e-reportit-action', $this->sources);

		$result = reportit_e2e_client('e2e_reportit_admin')->post('/plugins/reportit/templates.php', [
			'action'            => 'actions',
			'tab'               => 'general',
			'drp_action'        => "1'><i id=drp-x>",
			'chk_' . $template  => 'on',
		]);

		expect($result['body'])->toContain('Validation error for variable')
			->not->toContain('<i id=drp-x>');
	});

	it('escapes a report name on the report action page', function () {
		$template = reportit_e2e_make_template('e2e-reportit-reports', $this->sources);
		$owner    = (int) reportit_e2e_cell('SELECT id FROM user_auth WHERE username = ?', ['e2e_reportit_admin']);
		$report   = reportit_e2e_make_report('e2e-reportit-<b id=rpt-x>r</b>', $owner, $template);

		$result = reportit_e2e_client('e2e_reportit_admin')->post('/plugins/reportit/reportit.php', [
			'action'          => 'actions',
			'tab'             => 'general',
			'drp_action'      => '2',
			'chk_' . $report  => 'on',
		]);

		expect($result['body'])->toContain('e2e-reportit-&lt;b id=rpt-x&gt;r&lt;/b&gt;')
			->not->toContain('<b id=rpt-x>');
	});
});

describe('the report actions of a user who creates reports but does not manage them', function () {
	beforeEach(function () {
		$template = reportit_e2e_make_template('e2e-reportit-actions', $this->sources);

		$this->owner  = (int) reportit_e2e_cell('SELECT id FROM user_auth WHERE username = ?', ['e2e_reportit_owner']);
		$this->admin  = (int) reportit_e2e_cell('SELECT id FROM user_auth WHERE username = ?', ['e2e_reportit_admin']);
		$this->mine   = reportit_e2e_make_report('e2e-reportit-mine', $this->owner, $template);
		$this->theirs = reportit_e2e_make_report('e2e-reportit-theirs', $this->admin, $template);

		reportit_e2e_exec("UPDATE plugin_reportit_reports SET enabled = 'on' WHERE id IN (?, ?)", [$this->mine, $this->theirs]);
	});

	/**
	 * Submits a confirmed bulk action on the report list as the report owner.
	 *
	 * @param int[] $reports
	 */
	function reportit_e2e_owner_action(string $action, array $reports): array {
		return reportit_e2e_client('e2e_reportit_owner')->post('/plugins/reportit/reportit.php', [
			'action'         => 'actions',
			'tab'            => 'general',
			'drp_action'     => $action,
			'selected_items' => serialize(array_map('strval', $reports)),
		]);
	}

	function reportit_e2e_report_state(int $report): array {
		return reportit_e2e_rows('SELECT user_id, enabled FROM plugin_reportit_reports WHERE id = ?', [$report])[0];
	}

	it('acts on their own report', function () {
		$result = reportit_e2e_owner_action('4', [$this->mine]);

		expect($result['status'])->toBe(302)
			->and(reportit_e2e_report_state($this->mine)['enabled'])->toBe('');
	});

	it('refuses another user\'s report, alone or with their own, and changes neither', function (bool $with_own) {
		$result = reportit_e2e_owner_action('4', $with_own ? [$this->mine, $this->theirs] : [$this->theirs]);

		expect($result['body'])->toContain('Permission denied')
			->and(reportit_e2e_report_state($this->mine)['enabled'])->toBe('on')
			->and(reportit_e2e_report_state($this->theirs)['enabled'])->toBe('on');
	})->with(['alone' => false, 'with their own' => true]);

	it('refuses Take Ownership, even of their own report', function () {
		$result = reportit_e2e_owner_action('6', [$this->theirs]);

		expect($result['body'])->toContain('Permission denied')
			->and((int) reportit_e2e_report_state($this->theirs)['user_id'])->toBe($this->admin);

		$result = reportit_e2e_owner_action('6', [$this->mine]);

		expect($result['body'])->toContain('Permission denied')
			->and((int) reportit_e2e_report_state($this->mine)['user_id'])->toBe($this->owner);
	});

	it('refuses to change the data items of another user\'s report', function () {
		reportit_e2e_exec('INSERT INTO plugin_reportit_data_items (id, report_id, description) VALUES (?, ?, ?)', [990001, $this->theirs, 'e2e-item']);

		$result = reportit_e2e_client('e2e_reportit_owner')->post('/plugins/reportit/reportit.php?tab=items&id=' . $this->theirs, [
			'action'         => 'actions',
			'tab'            => 'items',
			'id'             => (string) $this->theirs,
			'drp_action'     => '1',
			'selected_items' => serialize(['990001']),
		]);

		expect($result['body'])->toContain('Permission denied')
			->and((int) reportit_e2e_cell('SELECT COUNT(*) FROM plugin_reportit_data_items WHERE report_id = ?', [$this->theirs]))->toBe(1);
	});

	it('lists only their own reports on the confirmation page', function () {
		$result = reportit_e2e_client('e2e_reportit_owner')->post('/plugins/reportit/reportit.php', [
			'action'               => 'actions',
			'tab'                  => 'general',
			'drp_action'           => '2',
			'chk_' . $this->mine   => 'on',
			'chk_' . $this->theirs => 'on',
		]);

		expect($result['body'])->toContain('e2e-reportit-mine')
			->not->toContain('e2e-reportit-theirs');
	});

	it('refuses the Take Ownership confirmation page', function () {
		$result = reportit_e2e_client('e2e_reportit_owner')->post('/plugins/reportit/reportit.php', [
			'action'               => 'actions',
			'tab'                  => 'general',
			'drp_action'           => '6',
			'chk_' . $this->theirs => 'on',
		]);

		expect($result['body'])->toContain('Permission denied')
			->not->toContain('e2e-reportit-theirs');
	});

	it('refuses the data item confirmation page of another user\'s report', function () {
		reportit_e2e_exec('INSERT INTO plugin_reportit_data_items (id, report_id, description) VALUES (?, ?, ?)', [990001, $this->theirs, 'e2e-item']);

		$result = reportit_e2e_client('e2e_reportit_owner')->post('/plugins/reportit/reportit.php?tab=items&id=' . $this->theirs, [
			'action'     => 'actions',
			'tab'        => 'items',
			'id'         => (string) $this->theirs,
			'drp_action' => '2',
			'chk_990001' => 'on',
		]);

		expect($result['body'])->toContain('Permission denied');
	});

	it('does not open a data item of another user\'s report through their own', function () {
		reportit_e2e_exec('INSERT INTO plugin_reportit_data_items (id, report_id, description) VALUES (?, ?, ?)', [990001, $this->theirs, 'e2e-reportit-their-item']);

		$result = reportit_e2e_client('e2e_reportit_owner')->request('GET', '/plugins/reportit/reportit.php?action=rrdlist_edit&tab=items&id=990001&report_id=' . $this->mine);

		expect($result['body'])->toContain('Permission denied')
			->not->toContain('e2e-reportit-their-item');
	});

	it('opens a data item of their own report', function () {
		reportit_e2e_exec('INSERT INTO plugin_reportit_data_items (id, report_id, description) VALUES (?, ?, ?)', [990002, $this->mine, 'e2e-reportit-my-item']);

		$result = reportit_e2e_client('e2e_reportit_owner')->request('GET', '/plugins/reportit/reportit.php?action=rrdlist_edit&tab=items&id=990002&report_id=' . $this->mine);

		expect($result['body'])->toContain('e2e-reportit-my-item')
			->not->toContain('Permission denied');
	});

	it('refuses email settings and data items saved without a report', function (array $fields) {
		$reports = (int) reportit_e2e_cell('SELECT COUNT(*) FROM plugin_reportit_reports');
		$items   = (int) reportit_e2e_cell('SELECT COUNT(*) FROM plugin_reportit_data_items WHERE report_id = 0');

		$result = reportit_e2e_client('e2e_reportit_owner')->post('/plugins/reportit/reportit.php', $fields);

		expect($result['body'])->toContain('Permission denied')
			->and((int) reportit_e2e_cell('SELECT COUNT(*) FROM plugin_reportit_reports'))->toBe($reports)
			->and((int) reportit_e2e_cell('SELECT COUNT(*) FROM plugin_reportit_data_items WHERE report_id = 0'))->toBe($items);
	})->with([
		'email settings' => [['action' => 'save', 'tab' => 'email', 'id' => '0', 'email_subject' => 'e2e', 'email_body' => 'e2e', 'email_format' => '1']],
		'a data item'    => [['action' => 'save', 'tab' => 'items', 'id' => '990003', 'report_id' => '0', 'start_day' => '0', 'end_day' => '6', 'start_time' => '0', 'end_time' => '0', 'subhead' => '']],
		'a data source'  => [['action' => 'actions', 'tab' => 'items', 'id' => '0', 'drp_action' => '3', 'selected_items' => serialize(['990003'])]],
	]);

	it('keeps their report when a save names another owner', function () {
		$result = reportit_e2e_client('e2e_reportit_owner')->post('/plugins/reportit/reportit.php', [
			'action'      => 'save',
			'tab'         => 'general',
			'id'          => (string) $this->mine,
			'template_id' => (string) reportit_e2e_cell('SELECT template_id FROM plugin_reportit_reports WHERE id = ?', [$this->mine]),
			'name'        => 'e2e-reportit-mine-renamed',
			'owner'       => (string) $this->admin,
			'sliding'     => 'on',
			'start_date'  => '2026-01-01',
			'end_date'    => '2026-01-02',
			'sched_type'  => '1',
			'start_at'    => '2026-01-01 00:00',
			'recur_every' => '1',
			'run_limit'   => '0',
		]);

		$report = reportit_e2e_rows('SELECT user_id, name FROM plugin_reportit_reports WHERE id = ?', [$this->mine])[0];

		expect($result['status'])->toBe(302)
			->and($report['name'])->toBe('e2e-reportit-mine-renamed')
			->and((int) $report['user_id'])->toBe($this->owner);
	});

	it('refuses the graph of another user\'s private report', function () {
		$result = reportit_e2e_client('e2e_reportit_owner')->request('GET', '/plugins/reportit/view.php?action=show_graph_overview&id=' . $this->theirs . '&rrd=1&cache=-1');

		expect($result['status'])->not->toBe(302)
			->and($result['body'])->toContain('Permission denied');
	});
});

describe('the page of a report with empty results', function () {
	beforeEach(function () {
		$template = reportit_e2e_make_template('e2e-reportit-empty', $this->sources);
		$admin    = (int) reportit_e2e_cell('SELECT id FROM user_auth WHERE username = ?', ['e2e_reportit_admin']);
		$metric   = (int) reportit_e2e_cell('SELECT id FROM plugin_reportit_measurands WHERE template_id = ?', [$template]);

		$this->report = reportit_e2e_make_report('e2e-reportit-empty', $admin, $template);
		$this->table  = 'plugin_reportit_results_' . $this->report;

		reportit_e2e_exec("UPDATE plugin_reportit_measurands SET visible = 'on', data_precision = 2 WHERE id = ?", [$metric]);
		reportit_e2e_exec("UPDATE plugin_reportit_reports SET ds_description = 'rit_e2e_out', rs_def = ?, start_date = '2026-01-01', end_date = '2026-01-01' WHERE id = ?", [$metric . '-1', $this->report]);
		reportit_e2e_exec("CREATE TABLE {$this->table} (id INT NOT NULL PRIMARY KEY, rit_e2e_out__$metric DOUBLE)");

		foreach ([990011 => null, 990012 => 0, 990013 => 2.5] as $id => $result) {
			reportit_e2e_exec("INSERT INTO {$this->table} VALUES (?, ?)", [$id, $result]);
			reportit_e2e_exec('INSERT INTO plugin_reportit_data_items (id, report_id) VALUES (?, ?)', [$id, $this->report]);
			reportit_e2e_exec("INSERT INTO data_template_data (local_data_id, data_template_id, name, name_cache) VALUES (?, ?, 'e2e', 'e2e')", [$id, REPORTIT_E2E_DATA_TEMPLATE]);
		}
	});

	afterEach(function () {
		if (reportit_e2e_config() !== null) {
			reportit_e2e_exec("DROP TABLE IF EXISTS {$this->table}");
			reportit_e2e_exec('DELETE FROM data_template_data WHERE data_template_id = ?', [REPORTIT_E2E_DATA_TEMPLATE]);
		}
	});

	it('shows them as NA and 0 as 0, and leaves them out of the summary', function (string $info, array $summary) {
		$result = reportit_e2e_client('e2e_reportit_admin')->request('GET', '/plugins/reportit/view.php?action=show_report&id=' . $this->report . '&info=' . $info);

		preg_match_all('#<td class=.right.[^>]*>\s*([^<]*?)\s*</td>#', $result['body'], $cells);

		expect($result['status'])->toBe(200)
			->and($cells[1])->toBe(array_merge(['NA', '0', '2.50'], $summary))
			->and((int) reportit_e2e_cell("SELECT status FROM plugin_config WHERE directory = 'reportit'"))->toBe(1);
	})->with([
		'no summary'         => ['-2', []],
		'every summary'      => ['-1', ['2.50', '0', '2.50', '1.25']],
		'one summary'        => ['2', ['0']],
		'an unknown summary' => ['99', []],
	]);
});
