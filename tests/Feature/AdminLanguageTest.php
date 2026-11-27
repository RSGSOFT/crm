<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Bot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLanguageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Bot::factory()->withPublishedPrompt()->create();
        $this->actingAs(User::factory()->create(['is_platform_admin' => true]));
    }

    public function test_the_panel_is_shown_in_the_default_language(): void
    {
        config(['app.locale' => 'uz']);
        app()->setLocale('uz');

        $this->get('/panel/bots')->assertOk()->assertSee('Botlar')->assertSee('Sinov savollari')->assertSee('Bilimlar');
    }

    public function test_a_person_can_switch_the_language_and_the_choice_is_remembered(): void
    {
        app()->setLocale('uz');

        $response = $this->from('/panel/bots')->post('/panel/locale/ru');

        $response->assertRedirect('/panel/bots')->assertCookie('locale', 'ru');

        $this->withCookie('locale', 'ru')->get('/panel/bots')->assertOk()->assertSee('Проверочные вопросы')->assertDontSee('Sinov savollari');
    }

    public function test_an_unknown_language_is_refused(): void
    {
        $this->post('/panel/locale/xx')->assertNotFound();
        $this->withCookie('locale', 'xx')->get('/panel/bots')->assertOk()->assertSee('Test questions');
    }

    public function test_every_text_has_an_uzbek_and_a_russian_wording(): void
    {
        $keys = [];

        foreach ([app_path(), resource_path('views')] as $root) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents($file->getPathname()), $found);
                    $keys = [...$keys, ...array_map(fn (string $key): string => str_replace("\\'", "'", $key), $found[1])];
                }
            }
        }

        $this->assertNotEmpty($keys);

        foreach (['uz', 'ru'] as $locale) {
            $lines = json_decode((string) file_get_contents(lang_path($locale.'.json')), true, flags: JSON_THROW_ON_ERROR);

            $this->assertSame([], array_values(array_diff(array_unique($keys), array_keys($lines))), "Texts without a {$locale} wording");
        }
    }
}
