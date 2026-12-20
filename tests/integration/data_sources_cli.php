<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Runs the report template data source helpers inside a real Cacti CLI
 * bootstrap, so the integration tests exercise core's prepared statement layer
 * against the real database. Usage:
 *
 *   php data_sources_cli.php <JSON object with data_template_id, template_id,
 *                             used_ids and names>
 *
 * Prints a JSON object with the unused data source rows and the abbreviations
 * of the measurands that use their names.
 */
if (PHP_SAPI !== 'cli') {
	http_response_code(404);

	exit;
}

chdir(dirname(__DIR__, 4));

require './include/cli_check.php';
require_once $config['base_path'] . '/plugins/reportit/lib/funct_shared.php';

$args = json_decode($argv[1], true);

print json_encode([
	'unused'     => reportit_get_unused_data_sources((int) $args['data_template_id'], $args['used_ids']),
	'measurands' => reportit_get_measurands_using_data_sources((int) $args['template_id'], $args['names']),
]);
