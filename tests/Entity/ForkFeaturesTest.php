<?php

namespace Tests\Entity;

use BookStack\Entities\Models\Book;
use BookStack\Entities\Models\Bookshelf;
use BookStack\Entities\Repos\PageRepo;
use Tests\TestCase;

/**
 * Prüft die eigenen Änderungen des Forks gegen den aktuellen Upstream-Stand.
 */
class ForkFeaturesTest extends TestCase
{
    protected function createBookInShelf(Bookshelf $shelf, string $name): Book
    {
        $this->asAdmin()->post($shelf->getUrl('/create-book'), [
            'name'             => $name,
            'description_html' => '<p>Beschreibung</p>',
        ])->assertRedirect();

        return Book::query()->where('name', '=', $name)->firstOrFail();
    }

    public function test_book_inherits_shelf_permissions_when_enabled()
    {
        $this->setSettings(['app-inherit-from-shelf' => 'true']);
        $shelf = $this->entities->shelf();
        $viewer = $this->users->viewer();
        $editor = $this->users->editor();
        $this->permissions->setEntityPermissions($shelf, ['view'], [$viewer->roles->first()]);

        $book = $this->createBookInShelf($shelf, 'Erbt vom Regal');

        $expected = $shelf->permissions()->orderBy('role_id')->get(['role_id', 'view', 'create', 'update', 'delete'])->toArray();
        $actual = $book->permissions()->orderBy('role_id')->get(['role_id', 'view', 'create', 'update', 'delete'])->toArray();
        $this->assertNotEmpty($expected);
        $this->assertEquals($expected, $actual);

        // Die vererbten Rechte wirken auch (Joint Permissions neu gebaut)
        $this->actingAs($viewer)->get($book->getUrl())->assertOk();
        $this->actingAs($editor)->get($book->getUrl())->assertNotFound();
    }

    public function test_book_does_not_inherit_shelf_permissions_when_disabled()
    {
        $shelf = $this->entities->shelf();
        $this->permissions->setEntityPermissions($shelf, ['view'], [$this->users->viewer()->roles->first()]);

        $book = $this->createBookInShelf($shelf, 'Erbt nicht');

        $this->assertEquals(0, $book->permissions()->count());
        $this->actingAs($this->users->editor())->get($book->getUrl())->assertOk();
    }

    public function test_detailed_shelf_view_lists_book_contents_when_enabled()
    {
        $shelf = Bookshelf::query()->whereHas('books')->firstOrFail();
        $book = $shelf->books()->firstOrFail();
        $admin = $this->users->admin();
        $this->actingAs($admin);
        $pageRepo = app(PageRepo::class);
        $pageRepo->publishDraft($pageRepo->getNewDraftPage($book), ['name' => 'Seite fuer Detailansicht', 'html' => '<p>x</p>']);
        setting()->putUser($admin, 'bookshelf_view_type', 'list');

        $resp = $this->actingAs($admin)->get($shelf->getUrl());
        $resp->assertOk();
        $resp->assertDontSee('Seite fuer Detailansicht');

        $this->setSettings(['app-show-pages-in-shelf-view' => 'true']);
        $resp = $this->actingAs($admin)->get($shelf->getUrl());
        $resp->assertOk();
        $this->withHtml($resp)->assertElementContains('.entity-list-item-children a', 'Seite fuer Detailansicht');
    }

    public function test_feature_settings_show_and_save_fork_toggles()
    {
        $resp = $this->asAdmin()->get('/settings/features');
        $resp->assertOk();
        $resp->assertSee('Detailed shelf view');
        $resp->assertSee('Inherit book permission from shelf');
        $this->withHtml($resp)->assertElementExists('input[name="setting-app-inherit-from-shelf"]');
        $this->withHtml($resp)->assertElementExists('input[name="setting-app-show-pages-in-shelf-view"]');

        $this->asAdmin()->post('/settings/features', [
            'setting-app-inherit-from-shelf'       => 'true',
            'setting-app-show-pages-in-shelf-view' => 'true',
        ])->assertRedirect('/settings/features');

        $this->assertTrue(setting('app-inherit-from-shelf'));
        $this->assertTrue(setting('app-show-pages-in-shelf-view'));
    }
}
