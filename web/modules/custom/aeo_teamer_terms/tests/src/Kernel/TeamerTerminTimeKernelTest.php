<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_teamer_terms\Kernel;

use Drupal\aeo_teamer_terms\Controller\TeamerTerminController;
use Drupal\aeo_teamer_terms\Entity\TeamerTermin;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use Symfony\Component\HttpFoundation\Request;

/**
 * T6: Termine erscheinen in Ortszeit, nicht in UTC.
 *
 * @group aeo_teamer_terms
 */
final class TeamerTerminTimeKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'field', 'text', 'filter', 'datetime', 'options',
    'aeo_teamer_terms',
  ];

  /**
   * Die Zeitzone vor dem Test.
   */
  private string $timezone;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('teamer_termin');
    $this->installConfig(['system', 'user', 'filter']);
    $user = User::create(['name' => 'teamer_a', 'status' => 1]);
    $user->save();
    $this->container->get('current_user')->setAccount($user);
    $this->timezone = date_default_timezone_get();
    date_default_timezone_set('Europe/Vienna');
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    date_default_timezone_set($this->timezone);
    parent::tearDown();
  }

  /**
   * Liste, Modal und Kalender zeigen Ortszeit in Sommer- und Winterzeit.
   */
  public function testMonthViewShowsLocalTime(): void {
    // 18:00 bis 20:00 Uhr Ortszeit.
    $this->createTermin('Sommer', '2027-07-14T16:00:00', '2027-07-14T18:00:00');
    $this->createTermin('Winter', '2027-01-14T17:00:00', '2027-01-14T19:00:00');

    foreach (['2027-07' => '14.07.2027', '2027-01' => '14.01.2027'] as $month => $date) {
      $build = $this->monthView($month);
      $cells = $build['#day_list']['#rows'][0]['data'];
      $this->assertSame($date, $cells[0]['data']);
      $this->assertSame('18:00 - 20:00', $cells[4]['data']);
      $this->assertSame($date, $build['#modals'][0]['datum_display']);
      $this->assertSame('18:00 - 20:00', $build['#modals'][0]['uhrzeit']);
    }
  }

  /**
   * Ein Termin kurz nach Mitternacht steht am richtigen Tag und Monat.
   */
  public function testMidnightBelongsToLocalDay(): void {
    // 01.07.2027, 00:30 Uhr Ortszeit.
    $this->createTermin('Nacht', '2027-06-30T22:30:00', NULL);

    $this->assertSame([], $this->monthView('2027-06')['#day_list']['#rows']);
    $build = $this->monthView('2027-07');
    $this->assertSame('01.07.2027', $build['#day_list']['#rows'][0]['data'][0]['data']);
    foreach ($build['#grid_cells'] as $cell) {
      if (!$cell['empty']) {
        $this->assertCount($cell['day'] === 1 ? 1 : 0, $cell['dots'], 'Tag ' . $cell['day']);
      }
    }
  }

  /**
   * Der Dashboard-Block zeigt Ortszeit und blendet nichts zu frueh aus.
   */
  public function testBlockShowsUpcomingInLocalTime(): void {
    $start = new DrupalDateTime('+30 minutes', 'UTC');
    $this->createTermin('Gleich', $start->format('Y-m-d\TH:i:s'), NULL);
    $this->createTermin('Vorbei', (new DrupalDateTime('-30 minutes', 'UTC'))->format('Y-m-d\TH:i:s'), NULL);

    $build = $this->container->get('plugin.manager.block')->createInstance('next_termine_block')->build();
    $this->assertCount(1, $build['#items'] ?? []);
    $markup = (string) $build['#items'][0]['#markup'];
    $this->assertStringContainsString('Gleich', $markup);
    $this->assertStringContainsString($start->setTimezone(new \DateTimeZone('Europe/Vienna'))->format('H:i') . ' Uhr', $markup);
  }

  /**
   * R22: Das Ende muss nach dem Beginn liegen.
   */
  public function testEndMustFollowStart(): void {
    $cases = [
      'vorher' => ['17:00', TRUE],
      'gleich' => ['18:00', TRUE],
      'danach' => ['19:00', FALSE],
      'ohne Ende' => ['', FALSE],
    ];
    foreach ($cases as $case => [$end, $rejected]) {
      $form_object = $this->container->get('entity_type.manager')->getFormObject('teamer_termin', 'add');
      $form_object->setEntity(TeamerTermin::create([]));
      $form_state = (new FormState())->setValues([
        'title' => [['value' => $case]],
        'datum' => [['value' => ['date' => '2027-07-14', 'time' => '18:00:00']]],
        'ende' => [['value' => ['date' => $end ? '2027-07-14' : '', 'time' => $end ? $end . ':00' : '']]],
        'typ' => 'meeting',
        'op' => 'Save',
      ]);
      $this->container->get('form_builder')->submitForm($form_object, $form_state);
      $this->assertSame($rejected, isset($form_state->getErrors()['ende']), $case);
      $form_state->clearErrors();
    }
  }

  /**
   * R22: Ungueltige Monate fallen auf den laufenden Monat zurueck.
   */
  public function testInvalidMonthFallsBack(): void {
    $current = $this->monthView('')['#month_label'];
    foreach (['2026-99', '2026-00', '0000-01'] as $month) {
      $this->assertSame($current, $this->monthView($month)['#month_label'], $month);
    }
    $this->assertSame('März 2027', $this->monthView('2027-03')['#month_label']);
  }

  /**
   * Ruft die Monatsansicht auf.
   */
  private function monthView(string $month): array {
    $request = Request::create('/teamer/termine', 'GET', ['monat' => $month]);
    $request->setSession($this->container->get('request_stack')->getSession());
    $this->container->get('request_stack')->push($request);
    return TeamerTerminController::create($this->container)->monatsansicht();
  }

  /**
   * Legt einen Termin mit UTC-Speicherwerten an.
   */
  private function createTermin(string $title, string $start, ?string $end): void {
    TeamerTermin::create(['title' => $title, 'datum' => $start, 'ende' => $end, 'typ' => 'meeting'])->save();
  }

}
