<?php

namespace Drupal\business_ledger;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\RequestException;

/**
 * Service for fetching exchange rates from the Serbian National Bank (NBS).
 */
class ExchangeRateService {

  /**
   * The HTTP client.
   *
   * @var \GuzzleHttp\ClientInterface
   */
  protected $httpClient;

  /**
   * The cache backend.
   *
   * @var \Drupal\Core\Cache\CacheBackendInterface
   */
  protected $cache;

  /**
   * The logger factory.
   *
   * @var \Drupal\Core\Logger\LoggerChannelFactoryInterface
   */
  protected $loggerFactory;

  /**
   * Constructs an ExchangeRateService object.
   *
   * @param \GuzzleHttp\ClientInterface $http_client
   *   The HTTP client.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache
   *   The cache backend.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory.
   */
  public function __construct(ClientInterface $http_client, CacheBackendInterface $cache, LoggerChannelFactoryInterface $logger_factory) {
    $this->httpClient = $http_client;
    $this->cache = $cache;
    $this->loggerFactory = $logger_factory;
  }

  /**
   * Get exchange rate for a currency on a specific date.
   *
   * @param string $currency
   *   The currency code (EUR, USD, etc.).
   * @param string $date
   *   The date in Y-m-d format.
   *
   * @return float|null
   *   The exchange rate or NULL if not available.
   */
  public function getExchangeRate($currency, $date) {
    // RSD to RSD is always 1.
    if ($currency === 'RSD') {
      return 1.0;
    }

    // Build cache ID.
    $cid = "business_ledger:exchange_rate:{$currency}:{$date}";

    // Check cache first.
    if ($cached = $this->cache->get($cid)) {
      return $cached->data;
    }

    // Fetch from NBS API.
    $rate = $this->fetchFromNbs($currency, $date);

    // Cache for 30 days.
    if ($rate !== NULL) {
      $this->cache->set($cid, $rate, time() + (30 * 24 * 60 * 60));
    }

    return $rate;
  }

  /**
   * Fetch exchange rate from NBS API via Kurs.resenje.org.
   *
   * Uses the Kurs API which provides NBS (National Bank of Serbia)
   * exchange rate data in JSON format.
   *
   * @param string $currency
   *   The currency code.
   * @param string $date
   *   The date in Y-m-d format.
   *
   * @return float|null
   *   The exchange rate or NULL if not available.
   */
  protected function fetchFromNbs($currency, $date) {
    try {
      // Kurs API endpoint provides NBS data in JSON format.
      // Format: https://kurs.resenje.org/api/v1/currencies/{CODE}/rates/{YYYY-MM-DD}
      $currency_code = strtolower($currency);
      $url = "https://kurs.resenje.org/api/v1/currencies/{$currency_code}/rates/{$date}";

      $response = $this->httpClient->request('GET', $url, [
        'timeout' => 10,
        'headers' => [
          'Accept' => 'application/json',
        ],
      ]);

      $json = (string) $response->getBody();
      $data = json_decode($json, TRUE);

      if ($data && isset($data['exchange_middle'])) {
        $rate = (float) $data['exchange_middle'];

        $this->loggerFactory->get('business_ledger')->info('Fetched exchange rate for @currency on @date: @rate', [
          '@currency' => $currency,
          '@date' => $date,
          '@rate' => $rate,
        ]);

        return $rate;
      }

    }
    catch (RequestException $e) {
      $this->loggerFactory->get('business_ledger')->error('Failed to fetch exchange rate from NBS: @message', [
        '@message' => $e->getMessage(),
      ]);
    }
    catch (\Exception $e) {
      $this->loggerFactory->get('business_ledger')->error('Error processing exchange rate: @message', [
        '@message' => $e->getMessage(),
      ]);
    }

    return NULL;
  }

}