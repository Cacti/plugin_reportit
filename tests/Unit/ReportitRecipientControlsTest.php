<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * The email tab's recipient controls send their request as a POST with the
 * CSRF token: Cacti refuses action=remove by GET, and form_save() reads only
 * $_POST. The remove link comes from html_recipient_remove_link(); the add
 * button is inline JavaScript, which Pest cannot run, so its request is
 * checked in the page source.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../lib/funct_html.php';
});

describe('the remove recipient link', function () {
	it('is posted by core through its cactiPostAction class', function () {
		expect(html_recipient_remove_link(3, 9))->toBe('<a class="deletequery fa fa-times cactiPostAction" href="#" data-url="reportit.php?action=remove&amp;id=3&amp;rec=9"></a>');
	});

	it('is the link the email tab prints', function () {
		$source = plugin_test_read_source('reportit.php');

		expect($source)->toContain("print html_recipient_remove_link((int) get_request_var('id'), (int) \$recipient['id']) . '</td>';")
			->and($source)->not->toContain('href="reportit.php?action=remove');
	});
});

describe('the add recipient button', function () {
	beforeEach(function () {
		preg_match("/\\$\\('#add_recipients_x'\\)\\.click\\(function\\(e\\) \\{\n.*?\n\t\t\t\\}\\);\n/s", plugin_test_read_source('reportit.php'), $matches);

		expect($matches)->toHaveCount(1, 'the add recipient handler was not found in reportit.php');

		$this->script = $matches[0];
	});

	it('posts the address and name with the CSRF token', function () {
		expect($this->script)->toContain("var request = cactiPreparePostRequest('reportit.php', {")
			->and($this->script)->toContain("action: 'recipient_add'")
			->and($this->script)->toContain("email_address: \$('#email_address').val()")
			->and($this->script)->toContain("email_recipient: \$('#email_recipient').val()")
			->and($this->script)->toContain('$.post(request.url, request.data)');
	});

	it('sends no GET request', function () {
		expect($this->script)->not->toContain('$.get(');
	});
});
