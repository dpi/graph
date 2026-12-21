<?php

declare(strict_types=1);

namespace Drupal\graph_field_test\Plugin\Field\FieldType;

use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\file\Plugin\Field\FieldType\FileFieldItemList;
use Drupal\file\Plugin\Field\FieldType\FileItem;

/**
 * A field type that extends the file field item, as the field types of other modules do.
 *
 * The field type id is not the id of a core field type.
 */
#[FieldType(
  id: 'graph_field_test_attachment',
  label: new TranslatableMarkup('Attachment'),
  description: new TranslatableMarkup('A file field with a separate field type id.'),
  category: 'file_upload',
  default_widget: 'file_generic',
  default_formatter: 'file_default',
  list_class: FileFieldItemList::class,
)]
final class AttachmentItem extends FileItem {
}
