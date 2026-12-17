<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * The report and template bulk actions, the template import and the report
 * recipient changes act only on a POST, which Cacti's CSRF token check
 * covers; any other method gets the 405 of core's csrf_require_post().
 * Cacti's include/global.php already refuses action=save and action=remove
 * without a POSTed token, but not the other actions. Each handler ends in exit, so it runs in a child process
 * through tests/support/handler_request.php.
 */

/**
 * Runs one page handler once in a child process.
 *
 * @param array<string, mixed> $handler The page, handler, libraries, request fields, session and fixtures.
 * @param string               $method  HTTP method of the request.
 *
 * @return array{code: int|false, writes: array<int, string>, session: array<string, mixed>, stderr: string}
 */
function reportit_test_run_handler(array $handler, string $method): array {
	$result = tempnam(sys_get_temp_dir(), 'reportit-handler-result');
	$env    = [
		'REPORTIT_HANDLER_REQUEST' => json_encode(['method' => $method] + $handler + [
			'session'                => (object) [],
			'db_fetch_assoc'         => (object) [],
			'db_fetch_row_prepared'  => (object) [],
			'db_fetch_cell_prepared' => (object) [],
			'globals'                => (object) [],
		]),
		'REPORTIT_HANDLER_RESULT'  => $result,
	];

	$process = proc_open(
		[PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'error_reporting=-1', dirname(__DIR__) . '/support/handler_request.php'],
		[0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
		$pipes,
		null,
		$env
	);

	fclose($pipes[0]);
	stream_get_contents($pipes[1]);
	$stderr = (string) stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	proc_close($process);

	$response = json_decode((string) file_get_contents($result), true);
	unlink($result);

	return [
		'code'    => $response['code'] ?? false,
		'writes'  => $response['writes'] ?? [],
		'session' => $response['session'] ?? [],
		'stderr'  => $stderr,
	];
}

dataset('reportit state changing handlers', [
	'report disable' => [[
		'page'                  => 'reportit.php',
		'handler'               => 'form_actions',
		'libraries'             => ['lib/funct_online.php', 'lib/funct_reports.php'],
		'fields'                => ['action' => 'actions', 'drp_action' => '4', 'selected_items' => serialize(['3'])],
		'session'               => ['sess_user_id' => 1],
		'db_fetch_row_prepared' => ['FROM plugin_reportit_reports' => ['user_id' => '1', 'public' => '']],
	], ['UPDATE plugin_reportit_reports' . "\n\t\tSET enabled = \"\"\n\t\tWHERE id = ?"], []],
	'template delete' => [[
		'page'           => 'templates.php',
		'handler'        => 'form_actions',
		'libraries'      => [],
		'fields'         => ['action' => 'actions', 'tab' => 'general', 'drp_action' => '1', 'selected_items' => serialize(['5'])],
		'db_fetch_assoc' => ['FROM plugin_reportit_templates' => [['id' => '5']]],
	], [
		'DELETE FROM plugin_reportit_templates WHERE id = ?',
		'DELETE FROM plugin_reportit_variables WHERE template_id = ?',
		'DELETE FROM plugin_reportit_measurands WHERE template_id = ?',
		'DELETE FROM plugin_reportit_data_source_items WHERE template_id = ?',
	], []],
	'template import' => [[
		'page'      => 'templates.php',
		'handler'   => 'template_import',
		'libraries' => [],
		'fields'    => ['action' => 'template_import'],
		'session'   => ['sess_reportit' => ['report_templates' => '<report_templates></report_templates>']],
	], [], ['sess_reportit' => []]],
	'recipient remove' => [[
		'page'                  => 'reportit.php',
		'handler'               => 'remove_recipient',
		'libraries'             => [],
		'fields'                => ['action' => 'remove', 'id' => '3', 'rec' => '9'],
		'db_fetch_row_prepared' => ['FROM plugin_reportit_reports' => ['user_id' => '1', 'public' => '']],
	], [
		"DELETE FROM plugin_reportit_recipients\n\t\tWHERE id = ?\n\t\tAND report_id = ?",
		"UPDATE plugin_reportit_reports\n\t\tSET retry_count = 0, retry_time = 0\n\t\tWHERE id = ?",
	], []],
	'recipient add' => [[
		'page'                   => 'reportit.php',
		'handler'                => 'form_save',
		'libraries'              => ['lib/funct_shared.php'],
		'fields'                 => ['action' => 'recipient_add', 'tab' => 'email', 'id' => '3', 'email_address' => 'ops@example.com', 'email_recipient' => 'Ops'],
		'globals'                => ['add_recipients' => true],
		'db_fetch_row_prepared'  => ['FROM plugin_reportit_reports' => ['user_id' => '1', 'public' => '']],
		'db_fetch_cell_prepared' => ['FROM user_auth' => '1'],
	], [
		"INSERT INTO plugin_reportit_recipients\n\t\t\t\t\t\t\t\t(report_id, email, name) VALUES (?,?,?)",
		"UPDATE plugin_reportit_reports\n\t\t\t\t\tSET retry_count = 0, retry_time = 0\n\t\t\t\t\tWHERE id = ?",
	], []],
]);

describe('reportit state changing handlers', function () {
	it('changes state for a POST', function (array $handler, array $writes, array $session) {
		$response = reportit_test_run_handler($handler, 'POST');

		expect($response['stderr'])->toBe('')
			->and($response['code'])->toBe(302)
			->and($response['writes'])->toBe($writes)
			->and($response['session'])->toMatchArray($session);
	})->with('reportit state changing handlers');

	it('refuses any other method with 405 and changes nothing', function (array $handler, array $writes, array $session, string $method) {
		$response = reportit_test_run_handler($handler, $method);

		expect($response['stderr'])->toBe('')
			->and($response['code'])->toBe(405)
			->and($response['writes'])->toBe([])
			->and($response['session'])->toMatchArray($handler['session'] ?? []);
	})->with('reportit state changing handlers')->with(['GET', 'HEAD']);
});
