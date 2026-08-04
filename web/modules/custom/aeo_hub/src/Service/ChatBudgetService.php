<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\State\StateInterface;

final class ChatBudgetService implements ChatBudgetServiceInterface {

  public function __construct(
    private readonly StateInterface $state,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  public function isAllowed(string $clientKey): bool {
    $config = $this->configFactory->get('aeo_hub.settings');
    $ipDailyLimit = (int) ($config->get('chat_budget_ip_daily') ?: 5000);
    $globalDailyLimit = (int) ($config->get('chat_budget_global_daily') ?: 100000);
    $globalMonthlyLimit = (int) ($config->get('chat_budget_global_monthly') ?: 1000000);

    $date = date('Ymd');
    $month = date('Ym');

    $hash = substr(md5($clientKey), 0, 8);
    $ipKey = 'aeo_chat_budget_' . $date . '_' . $hash;
    $globalDayKey = 'aeo_chat_budget_global_' . $date;
    $globalMonthKey = 'aeo_chat_budget_month_' . $month;

    $ipUsed = (int) $this->state->get($ipKey, 0);
    $globalDayUsed = (int) $this->state->get($globalDayKey, 0);
    $globalMonthUsed = (int) $this->state->get($globalMonthKey, 0);

    if ($ipUsed >= $ipDailyLimit) {
      return FALSE;
    }
    if ($globalDayUsed >= $globalDailyLimit) {
      return FALSE;
    }
    if ($globalMonthUsed >= $globalMonthlyLimit) {
      return FALSE;
    }

    return TRUE;
  }

  public function increment(string $clientKey, int $tokens): void {
    $date = date('Ymd');
    $month = date('Ym');

    $hash = substr(md5($clientKey), 0, 8);
    $ipKey = 'aeo_chat_budget_' . $date . '_' . $hash;
    $globalDayKey = 'aeo_chat_budget_global_' . $date;
    $globalMonthKey = 'aeo_chat_budget_month_' . $month;

    $this->state->set($ipKey, (int) $this->state->get($ipKey, 0) + $tokens);
    $this->state->set($globalDayKey, (int) $this->state->get($globalDayKey, 0) + $tokens);
    $this->state->set($globalMonthKey, (int) $this->state->get($globalMonthKey, 0) + $tokens);
  }

  public function getUsage(): array {
    $config = $this->configFactory->get('aeo_hub.settings');
    $globalDailyLimit = (int) ($config->get('chat_budget_global_daily') ?: 100000);
    $globalMonthlyLimit = (int) ($config->get('chat_budget_global_monthly') ?: 1000000);

    $date = date('Ymd');
    $month = date('Ym');

    $globalDayKey = 'aeo_chat_budget_global_' . $date;
    $globalMonthKey = 'aeo_chat_budget_month_' . $month;

    return [
      'today' => (int) $this->state->get($globalDayKey, 0),
      'today_limit' => $globalDailyLimit,
      'month' => (int) $this->state->get($globalMonthKey, 0),
      'month_limit' => $globalMonthlyLimit,
    ];
  }

}