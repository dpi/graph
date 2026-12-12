<?php

/**
 * @file
 * Partial database of a site with Audit Files 4.2.x installed.
 *
 * Adds the last 4.x schema version of the module, the 4.x settings, and the 4.x permissions on a new role and on the
 * authenticated role. The module is not in core.extension: AuditfilesUpdateTest adds the module after the graph and
 * Pinto modules are installed.
 */

declare(strict_types=1);

use Drupal\Core\Database\Database;

$connection = Database::getConnection();

$connection->merge('key_value')
  ->condition('collection', 'system.schema')
  ->condition('name', 'auditfiles')
  ->fields([
    'collection' => 'system.schema',
    'name' => 'auditfiles',
    'value' => 'i:8003;',
  ])
  ->execute();

$read = static function (string $name) use ($connection): array {
  $data = $connection->select('config')
    ->fields('config', ['data'])
    ->condition('collection', '')
    ->condition('name', $name)
    ->execute()
    ->fetchField();
  $data = \is_string($data) ? \unserialize($data, ['allowed_classes' => FALSE]) : NULL;
  \assert(\is_array($data));
  return $data;
};
$write = static function (string $name, array $data) use ($connection): void {
  $connection->merge('config')
    ->condition('collection', '')
    ->condition('name', $name)
    ->fields([
      'collection' => '',
      'name' => $name,
      'data' => \serialize($data),
    ])
    ->execute();
};

$write('auditfiles.settings', [
  'auditfiles_file_system_path' => 'public',
  'auditfiles_exclude_files' => '.htaccess',
  'auditfiles_exclude_extensions' => '',
  'auditfiles_exclude_paths' => 'color;css;ctools;js',
  'auditfiles_include_domains' => '',
  'auditfiles_report_options_items_per_page' => 50,
  'auditfiles_report_options_maximum_records' => 250,
  'auditfiles_report_options_date_format' => 'long',
  'auditfiles_merge_file_references_show_single_file_names' => FALSE,
]);

$write('user.role.auditor', [
  'uuid' => 'a7c1bd2e-5f0b-4f43-9d0e-2b8f3c6a1e44',
  'langcode' => 'en',
  'status' => TRUE,
  'dependencies' => ['module' => ['auditfiles']],
  'id' => 'auditor',
  'label' => 'Auditor',
  'weight' => 3,
  'is_admin' => FALSE,
  'permissions' => ['access audit files reports', 'configure audit files reports'],
]);

$authenticated = $read('user.role.authenticated');
$authenticated['permissions'][] = 'access audit files reports';
$write('user.role.authenticated', $authenticated);
