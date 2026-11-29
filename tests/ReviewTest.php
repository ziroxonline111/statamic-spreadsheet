<?php

namespace KareliaLabs\Spreadsheet\Tests;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\User;

class ReviewTest extends TestCase
{
    protected function tearDown(): void
    {
        File::deleteDirectory(__DIR__.'/__fixtures__/revisions');

        parent::tearDown();
    }

    private function rows($user = null): array
    {
        return $this->actingAs($user ?? $this->super())->getJson(cp_route('karelia-spreadsheet.rows', 'blog'))->assertOk()->json();
    }

    private function save(string $id, array $values, $user = null): array
    {
        return $this->actingAs($user ?? $this->super())
            ->postJson(cp_route('karelia-spreadsheet.save', 'blog'), ['changes' => [['id' => $id, 'values' => $values]]])
            ->assertOk()
            ->json('results.'.$id);
    }

    #[Test]
    public function every_editable_column_saves_back_unchanged()
    {
        $collection = $this->blog([
            ['handle' => 'markdown_text', 'field' => ['type' => 'markdown']],
            ['handle' => 'colour_hex', 'field' => ['type' => 'color']],
            ['handle' => 'opens', 'field' => ['type' => 'time']],
            ['handle' => 'weight', 'field' => ['type' => 'float']],
            ['handle' => 'rating', 'field' => ['type' => 'range', 'min' => 0, 'max' => 10]],
            ['handle' => 'sizes', 'field' => ['type' => 'select', 'multiple' => true, 'options' => ['s' => 'Small', 'm' => 'Medium']]],
            ['handle' => 'tone', 'field' => ['type' => 'radio', 'options' => ['warm' => 'Warm', 'cold' => 'Cold']]],
            ['handle' => 'align', 'field' => ['type' => 'button_group', 'options' => ['left' => 'Left', 'right' => 'Right']]],
            ['handle' => 'extras', 'field' => ['type' => 'checkboxes', 'options' => ['a' => 'A', 'b' => 'B']]],
            ['handle' => 'reviewer', 'field' => ['type' => 'users', 'max_items' => 1]],
            ['handle' => 'starts', 'field' => ['type' => 'date', 'time_enabled' => true]],
            ['handle' => 'day', 'field' => ['type' => 'date']],
        ]);
        $collection->dated(true)->save();

        $reviewer = User::make()->email('rev@example.com')->set('name', 'Rev');
        $reviewer->save();

        $data = [
            'title' => 'Apples',
            'excerpt' => "Line one\nLine two",
            'markdown_text' => '**Bold** text',
            'price' => 5,
            'featured' => true,
            'colour' => 'red',
            'tags' => ['news'],
            'related' => 'b',
            'colour_hex' => '#ff0000',
            'opens' => '09:30',
            'weight' => 2.5,
            'rating' => 7,
            'sizes' => ['s', 'm'],
            'tone' => 'warm',
            'align' => 'right',
            'extras' => ['b'],
            'reviewer' => $reviewer->id(),
            'starts' => '2026-11-29 10:00',
            // Statamic 6 saves dates with a time by default, even when the time is hidden.
            'day' => '2026-11-29 00:00',
        ];

        Entry::make()->collection('blog')->id('b')->slug('b')->date('2026-11-01')->data(['title' => 'Bananas'])->save();
        Entry::make()->collection('blog')->id('a')->slug('a')->date('2026-11-29')->data($data)->save();

        $row = collect($this->rows()['rows'])->firstWhere('_id', 'a');
        $editable = collect($row)->except(['_id', '_blueprint', '_edit_url', '_url', '_status', '_has_origin', '_can_edit', '_can_publish', '_updated_at', '_locked', 'body', 'notes'])->all();

        $result = $this->save('a', $editable);

        $this->assertTrue($result['ok'], json_encode($result['errors']));

        $after = Entry::find('a');
        foreach ($data as $key => $value) {
            $this->assertSame($value, $after->get($key), "The {$key} field changed when saved back as it was shown.");
        }
        $this->assertSame('2026-11-29', $after->date()->format('Y-m-d'));
    }

    #[Test]
    public function looking_up_ids_only_names_items_the_user_may_see()
    {
        $this->blog([
            ['handle' => 'reviewer', 'field' => ['type' => 'users']],
            ['handle' => 'anything', 'field' => ['type' => 'entries']],
        ]);
        Collection::make('secret')->title('Secret')->save();
        Entry::make()->collection('secret')->id('s1')->slug('s1')->data(['title' => 'Merger plans'])->save();

        $boss = User::make()->email('boss@example.com')->set('name', 'The Boss');
        $boss->save();

        $editor = $this->editor(['use spreadsheet', 'view blog entries', 'edit blog entries']);

        $entries = $this->actingAs($editor)
            ->getJson(cp_route('karelia-spreadsheet.lookup', ['handle' => 'blog', 'field' => 'related', 'ids' => ['s1']]))
            ->assertOk()
            ->json('labels');
        $this->assertNotSame('Merger plans', $entries['s1']['title'] ?? null);
        $this->assertTrue($entries['s1']['missing'] ?? false);

        $users = $this->actingAs($editor)
            ->getJson(cp_route('karelia-spreadsheet.lookup', ['handle' => 'blog', 'field' => 'reviewer', 'ids' => [$boss->id()]]))
            ->assertOk();
        $users->assertDontSee('The Boss')->assertDontSee('boss@example.com');

        // A field that allows every collection still hides one the user may not view.
        $any = $this->actingAs($editor)
            ->getJson(cp_route('karelia-spreadsheet.lookup', ['handle' => 'blog', 'field' => 'anything', 'ids' => ['s1']]))
            ->assertOk()
            ->json('labels');
        $this->assertNotSame('Merger plans', $any['s1']['title'] ?? null);
        $this->assertTrue($any['s1']['missing'] ?? false);

        $this->actingAs($this->super())
            ->getJson(cp_route('karelia-spreadsheet.lookup', ['handle' => 'blog', 'field' => 'anything', 'ids' => ['s1']]))
            ->assertJsonPath('labels.s1.title', 'Merger plans');

        // A super user still gets the names.
        $this->actingAs($this->super())
            ->getJson(cp_route('karelia-spreadsheet.lookup', ['handle' => 'blog', 'field' => 'reviewer', 'ids' => [$boss->id()]]))
            ->assertSee('The Boss');
    }

    #[Test]
    public function with_revisions_the_status_is_changed_on_the_entry_page_only()
    {
        config(['statamic.revisions.enabled' => true, 'statamic.revisions.path' => __DIR__.'/__fixtures__/revisions']);
        $this->blog()->revisionsEnabled(true)->save();
        Entry::make()->collection('blog')->id('a')->slug('a')->published(false)->data(['title' => 'Apples'])->save();

        $row = $this->rows()['rows'][0];
        $this->assertContains('published', $row['_locked']);

        $result = $this->save('a', ['published' => true]);
        $this->assertFalse($result['ok']);
        $this->assertArrayHasKey('published', $result['errors']);
        $this->assertFalse(Entry::find('a')->published());
    }

    #[Test]
    public function with_revisions_the_grid_shows_the_working_copy_it_saves_to()
    {
        config(['statamic.revisions.enabled' => true, 'statamic.revisions.path' => __DIR__.'/__fixtures__/revisions']);
        $this->blog()->revisionsEnabled(true)->save();
        Entry::make()->collection('blog')->id('a')->slug('a')->data(['title' => 'Live title', 'price' => 5])->save();

        $entry = Entry::find('a');
        $draft = clone $entry;
        $draft->set('title', 'Draft title');
        $draft->makeWorkingCopy()->save();

        $row = $this->rows()['rows'][0];
        $this->assertSame('Draft title', $row['title']);
        $this->assertSame('published', $row['_status']);

        $result = $this->save('a', ['price' => 6]);
        $this->assertTrue($result['ok']);
        $this->assertSame('Draft title', $result['row']['title']);
        $this->assertSame('Draft title', Entry::find('a')->fromWorkingCopy()->get('title'));
        $this->assertSame('Live title', Entry::find('a')->get('title'));
    }
}
