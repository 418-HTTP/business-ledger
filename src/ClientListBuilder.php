<?php

namespace Drupal\business_ledger;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Link;

/**
 * Defines a class to build a listing of Client entities.
 *
 * @ingroup business_ledger
 */
class ClientListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function render() {
    $build['#attached']['library'][] = 'business_ledger/entity-pages';
    $build['#attached']['library'][] = 'business_ledger/navigation';

    // Add navigation.
    $build['navigation'] = [
      '#theme' => 'business_ledger_navigation',
      '#current_route' => 'entity.bl_client.collection',
    ];

    $build['header'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['bl-entity-header']],
    ];

    $build['header']['title'] = [
      '#type' => 'html_tag',
      '#tag' => 'h1',
      '#value' => $this->t('Clients'),
    ];

    $build['header']['actions'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['bl-entity-header__actions']],
    ];

    $build['header']['actions']['add'] = [
      '#type' => 'link',
      '#title' => $this->t('Add Client'),
      '#url' => \Drupal\Core\Url::fromRoute('entity.bl_client.add_form'),
      '#attributes' => ['class' => ['bl-button', 'bl-button--primary']],
    ];

    $build['table'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['bl-entity-list']],
    ];

    $build['table']['content'] = parent::render();

    $build['#type'] = 'container';
    $build['#attributes'] = ['class' => ['bl-entity-page']];

    return $build;
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader() {
    $header['name'] = $this->t('Name');
    $header['email'] = $this->t('Email');
    $header['phone'] = $this->t('Phone');
    $header['country'] = $this->t('Country');
    $header['city'] = $this->t('City');
    $header['tax_id'] = $this->t('Tax ID (PIB)');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity) {
    /** @var \Drupal\business_ledger\Entity\ClientInterface $entity */
    $row['name'] = [
      'data' => Link::createFromRoute(
        $entity->label(),
        'entity.bl_client.canonical',
        ['bl_client' => $entity->id()]
      ),
      'class' => ['entity-label'],
    ];
    $row['email'] = $entity->get('email')->value ?: '-';
    $row['phone'] = $entity->get('phone')->value ?: '-';
    $row['country'] = $entity->get('country')->value ?: '-';
    $row['city'] = $entity->get('city')->value ?: '-';
    $row['tax_id'] = $entity->get('tax_id')->value ?: '-';
    return $row + parent::buildRow($entity);
  }

}