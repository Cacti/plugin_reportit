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
 *
 * With user, graphs and data_sources in the JSON object it prints which of the
 * graphs Cacti shows to the user and which of the data sources the user may use
 * in a report.
 */
if (PHP_SAPI !== 'cli') {
	http_response_code(404);

	exit;
}

chdir(dirname(__DIR__, 4));

require './include/cli_check.php';
require_once $config['base_path'] . '/plugins/reportit/lib/funct_shared.php';

$args = json_decode($argv[1], true);

if (isset($args['user'])) {
	$total = 0;
	$ids   = fn (array $values): string => implode(',', array_map('intval', $values));

	print json_encode([
		'graphs'       => array_map('intval', array_column(get_allowed_graphs('gl.id IN (' . $ids($args['graphs']) . ')', 'gl.id', '', $total, (int) $args['user']), 'local_graph_id')),
		'data_sources' => array_map('intval', array_column(db_fetch_assoc('SELECT dl.id
			FROM data_local AS dl
			WHERE dl.id IN (' . $ids($args['data_sources']) . ')
			AND ' . reportit_device_sql((int) $args['user'], 'dl') . '
			ORDER BY dl.id'), 'id')),
	]);

	exit;
}

print json_encode([
	'unused'     => reportit_get_unused_data_sources((int) $args['data_template_id'], $args['used_ids']),
	'measurands' => reportit_get_measurands_using_data_sources((int) $args['template_id'], $args['names']),
]);
