<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_extensibility\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a Crusher ERP feature plugin.
 *
 * Example:
 * #[CrusherFeature(
 *   id: 'royalty_palika_export',
 *   label: new TranslatableMarkup('Palika royalty export'),
 *   description: new TranslatableMarkup('Extra CSV for local Palika.'),
 *   category: 'compliance',
 * )]
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class CrusherFeature extends Plugin {

  /**
   * Constructs a CrusherFeature attribute.
   *
   * @param string $id
   *   Plugin ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   Human label.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $description
   *   Optional description.
   * @param string $category
   *   Feature category (compliance|ops|hardware|reporting).
   * @param class-string|null $deriver
   *   Optional deriver.
   */
  public function __construct(
    public readonly string $id,
    public readonly TranslatableMarkup $label,
    public readonly ?TranslatableMarkup $description = NULL,
    public readonly string $category = 'ops',
    public readonly ?string $deriver = NULL,
  ) {
    parent::__construct($id, $deriver);
  }

}
