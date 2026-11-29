<?php

namespace KareliaLabs\Spreadsheet\Tests;

use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Entry;

/**
 * Dates on a site whose app timezone is not UTC. The grid gets dates in the
 * date fieldtype's own format (UTC ISO when there is a time), like the entry form.
 */
class TimezoneTest extends TestCase
{
    protected function resolveApplicationConfiguration($app)
    {
        parent::resolveApplicationConfiguration($app);
        $app['config']->set('app.timezone', 'Europe/Stockholm');
    }

    protected function setUp(): void
    {
        parent::setUp();
        date_default_timezone_set('Europe/Stockholm');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set('UTC');
        parent::tearDown();
    }

    private function row(): array
    {
        return $this->actingAs($this->super())->getJson(cp_route('karelia-spreadsheet.rows', 'blog'))->json('rows.0');
    }

    private function save(array $values): array
    {
        return $this->actingAs($this->super())
            ->postJson(cp_route('karelia-spreadsheet.save', 'blog'), ['changes' => [['id' => 'a', 'values' => $values]]])
            ->assertOk()
            ->json('results.a');
    }

    #[Test]
    public function a_date_field_with_a_time_is_shown_in_utc_and_saved_back_in_the_app_timezone()
    {
        $this->blog([['handle' => 'starts', 'field' => ['type' => 'date', 'time_enabled' => true]]]);
        Entry::make()->collection('blog')->id('a')->slug('a')->data(['title' => 'A', 'starts' => '2026-11-29 10:00'])->save();

        $this->assertSame('2026-11-29T09:00:00.000Z', $this->row()['starts']);

        $result = $this->save(['starts' => '2026-11-29T11:30:00.000Z']);
        $this->assertTrue($result['ok'], json_encode($result['errors']));
        $this->assertSame('2026-11-29 12:30', Entry::find('a')->get('starts'));
        $this->assertSame('2026-11-29T11:30:00.000Z', $result['row']['starts']);
    }

    #[Test]
    public function the_entry_date_with_a_time_round_trips()
    {
        $collection = $this->blog([['handle' => 'date', 'field' => ['type' => 'date', 'time_enabled' => true]]]);
        $collection->dated(true)->save();
        Entry::make()->collection('blog')->id('a')->slug('a')->date('2026-11-29-1000')->data(['title' => 'A'])->save();

        $this->assertSame('2026-11-29T09:00:00.000Z', $this->row()['date']);

        $result = $this->save(['date' => '2026-12-24T14:00:00.000Z']);
        $this->assertTrue($result['ok'], json_encode($result['errors']));
        $this->assertSame('2026-12-24 15:00', Entry::find('a')->date()->setTimezone('Europe/Stockholm')->format('Y-m-d H:i'));
        $this->assertSame('2026-12-24T14:00:00.000Z', $result['row']['date']);
    }

    #[Test]
    public function a_date_with_the_time_hidden_keeps_its_day()
    {
        // Statamic 6's default date format has a time even when the picker hides it,
        // so the entry form sends local midnight as UTC. The grid does the same.
        $collection = $this->blog([['handle' => 'day', 'field' => ['type' => 'date']]]);
        $collection->dated(true)->save();
        Entry::make()->collection('blog')->id('a')->slug('a')->date('2026-11-29')->data(['title' => 'A', 'day' => '2026-11-29'])->save();

        $row = $this->row();
        $this->assertSame('2026-11-28T23:00:00.000Z', $row['date']);
        $this->assertSame('2026-11-28T23:00:00.000Z', $row['day']);

        $result = $this->save(['date' => '2026-11-29T23:00:00.000Z', 'day' => '2026-11-30T23:00:00.000Z']);
        $this->assertTrue($result['ok'], json_encode($result['errors']));
        $this->assertSame('2026-11-29T23:00:00.000Z', $result['row']['date']);
        $this->assertSame('2026-11-30T23:00:00.000Z', $result['row']['day']);
        $this->assertSame('2026-11-30', Entry::find('a')->date()->setTimezone('Europe/Stockholm')->format('Y-m-d'));
        $this->assertSame('2026-12-01 00:00', Entry::find('a')->get('day'));
    }

    #[Test]
    public function a_date_field_with_a_date_only_format_is_sent_as_a_plain_date()
    {
        $this->blog([['handle' => 'day', 'field' => ['type' => 'date', 'format' => 'Y-m-d']]]);
        Entry::make()->collection('blog')->id('a')->slug('a')->data(['title' => 'A', 'day' => '2026-11-29'])->save();

        $this->assertSame('2026-11-29', $this->row()['day']);

        $result = $this->save(['day' => '2026-12-02']);
        $this->assertTrue($result['ok'], json_encode($result['errors']));
        $this->assertSame('2026-12-02', $result['row']['day']);
        $this->assertSame('2026-12-02', Entry::find('a')->get('day'));
    }
}
