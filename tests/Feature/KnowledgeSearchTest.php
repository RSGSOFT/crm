<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Chunker;
use App\Knowledge\Indexer;
use App\Knowledge\Retriever;
use App\Knowledge\TextNormalizer;
use App\Models\Bot;
use App\Models\KnowledgeDocument;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KnowledgeSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_uzbek_in_cyrillic_latin_and_any_apostrophe_has_one_search_form(): void
    {
        $normalizer = new TextNormalizer;

        $this->assertSame('ozbekiston', $normalizer->searchForm('Ўзбекистон'));
        $this->assertSame('ozbekiston', $normalizer->searchForm('O‘zbekiston'));
        $this->assertSame('ozbekiston', $normalizer->searchForm("o'zbekiston"));
        $this->assertSame('ozbekiston', $normalizer->searchForm('Oʻzbekiston!'));
        $this->assertSame('togri gisht', $normalizer->searchForm('тўғри ғишт'));
        $this->assertSame("O'zbekiston g'isht", $normalizer->clean("O‘zbekiston   g`isht\r\n"));
    }

    public function test_search_terms_are_distinct_and_drop_one_letter_words(): void
    {
        $this->assertSame(['dostavka', 'tashkent'], (new TextNormalizer)->terms('Доставка в Ташкент, доставка?'));
    }

    public function test_long_text_is_cut_into_overlapping_chunks_within_the_size(): void
    {
        $paragraph = 'Доставка по городу занимает один день и стоит двадцать тысяч сум.';
        $text = implode("\n\n", array_fill(0, 12, $paragraph));

        $chunks = (new Chunker)->split($text, size: 300, overlap: 60);

        $this->assertGreaterThan(2, count($chunks));

        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(300 + 60, mb_strlen($chunk));
        }

        $this->assertStringContainsString('Доставка по городу', $chunks[0]);
        $this->assertStringContainsString(mb_substr($chunks[0], -20), $chunks[1]);
    }

    public function test_a_paragraph_longer_than_a_chunk_is_cut_at_word_borders(): void
    {
        $chunks = (new Chunker)->split(str_repeat('слово ', 200), size: 200, overlap: 0);

        $this->assertGreaterThan(4, count($chunks));

        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(200, mb_strlen($chunk));
            $this->assertStringEndsWith('слово', $chunk);
        }
    }

    public function test_a_latin_question_finds_a_cyrillic_document_and_the_reverse(): void
    {
        $bot = Bot::factory()->create();
        $this->document($bot, 'Етказиб бериш', 'Тошкент шаҳри бўйлаб етказиб бериш бепул. Вилоятларга уч кунда.');
        $this->document($bot, 'Kafolat', "Barcha mahsulotlarga 12 oy kafolat beriladi. To'lov naqd yoki karta orqali.");

        $retriever = app(Retriever::class);

        $this->assertSame('Етказиб бериш', $retriever->search($bot, 'yetkazib berish bepulmi? Toshkent')[0]->title);
        $this->assertSame('Kafolat', $retriever->search($bot, 'кафолат')[0]->title);
        $this->assertSame('Kafolat', $retriever->search($bot, 'to‘lov')[0]->title);
        $this->assertSame([], $retriever->search($bot, 'космос'));
        $this->assertSame([], $retriever->search($bot, '?!'));
    }

    public function test_the_best_matching_passage_comes_first_and_the_limit_holds(): void
    {
        $bot = Bot::factory()->create();
        $this->document($bot, 'Доставка', 'Доставка в Самарканд занимает три дня.');
        $this->document($bot, 'Оплата', 'Оплата наличными. Доставка оплачивается отдельно.');
        $this->document($bot, 'Адрес', 'Наш склад находится в Ташкенте.');

        $hits = app(Retriever::class)->search($bot, 'доставка Самарканд', 2);

        $this->assertCount(2, $hits);
        $this->assertSame('Доставка', $hits[0]->title);
        $this->assertGreaterThan($hits[1]->score, $hits[0]->score);
    }

    public function test_a_bot_sees_its_own_and_shared_documents_but_never_another_bots(): void
    {
        $bot = Bot::factory()->create();
        $sibling = Bot::factory()->create(['workspace_id' => $bot->workspace_id]);
        $foreign = Bot::factory()->create();

        $this->document($bot, 'Свой', 'Секретное слово альфа.');
        $this->document($sibling, 'Соседа', 'Секретное слово альфа у соседа.');
        $this->document($foreign, 'Чужой', 'Секретное слово альфа у чужого.');
        $this->shared($bot->workspace, 'Общий', 'Секретное слово альфа для всех ботов.');
        $this->shared($foreign->workspace, 'Чужой общий', 'Секретное слово альфа чужой компании.');

        $titles = array_map(fn ($hit): string => $hit->title, app(Retriever::class)->search($bot, 'альфа', 10));
        sort($titles);

        $this->assertSame(['Общий', 'Свой'], $titles);
    }

    public function test_a_document_that_is_not_indexed_is_not_found(): void
    {
        $bot = Bot::factory()->create();
        KnowledgeDocument::create([
            'workspace_id' => $bot->workspace_id, 'bot_id' => $bot->id, 'title' => 'Черновик', 'content' => 'альфа',
        ]);

        $this->assertSame([], app(Retriever::class)->search($bot, 'альфа'));
    }

    public function test_reindexing_replaces_the_old_passages(): void
    {
        $bot = Bot::factory()->create();
        $document = $this->document($bot, 'Часы работы', 'Работаем с 9 до 18.');

        $document->update(['content' => 'Работаем круглосуточно.']);
        app(Indexer::class)->index($document);

        $this->assertSame(1, $document->chunks()->count());
        $this->assertSame([], app(Retriever::class)->search($bot, 'до 18'));
        $this->assertCount(1, app(Retriever::class)->search($bot, 'круглосуточно'));
        $this->assertNotNull($document->fresh()->indexed_at);
    }

    public function test_knowledge_add_saves_a_draft_and_goes_live_only_when_published(): void
    {
        $bot = Bot::factory()->create(['enabled_tools' => ['search_knowledge']]);
        $path = tempnam(sys_get_temp_dir(), 'kb').'.md';

        file_put_contents($path, "Гарантия на технику 24 месяца.\n\nСервисный центр в Ташкенте.");
        $this->artisan('knowledge:add', ['bot' => $bot->id, 'path' => $path, '--title' => 'Гарантия'])
            ->expectsOutputToContain('added as a draft')
            ->assertSuccessful();

        $this->assertSame([], app(Retriever::class)->search($bot, 'гарантия'));

        file_put_contents($path, 'Гарантия на технику 36 месяцев.');
        $this->artisan('knowledge:add', ['bot' => $bot->uuid, 'path' => $path, '--title' => 'Гарантия', '--publish' => true])
            ->expectsOutputToContain('published in release 1')
            ->assertSuccessful();

        $this->assertSame(1, KnowledgeDocument::count());
        $this->assertStringContainsString('36 месяцев', app(Retriever::class)->search($bot, 'гарантия')[0]->content);

        $this->artisan('knowledge:add', ['bot' => $bot->id, 'path' => $path, '--title' => 'Общие условия', '--shared' => true])
            ->expectsOutputToContain('live for every bot')
            ->assertSuccessful();
        @unlink($path);

        $sibling = Bot::factory()->create(['workspace_id' => $bot->workspace_id]);
        $this->assertSame('Общие условия', app(Retriever::class)->search($sibling, 'гарантия')[0]->title);
    }

    public function test_knowledge_search_shows_what_the_bot_would_find(): void
    {
        $bot = Bot::factory()->create();
        $this->document($bot, 'Kafolat', 'Barcha mahsulotlarga 12 oy kafolat beriladi.');

        $this->artisan('knowledge:search', ['bot' => $bot->id, 'query' => 'кафолат'])
            ->expectsOutputToContain('Kafolat')
            ->assertSuccessful();
        $this->artisan('knowledge:search', ['bot' => $bot->id, 'query' => 'космос'])
            ->expectsOutputToContain('Nothing found')
            ->assertSuccessful();
    }

    public function test_knowledge_add_refuses_a_missing_or_unsupported_file(): void
    {
        $bot = Bot::factory()->create();

        $this->artisan('knowledge:add', ['bot' => $bot->id, 'path' => 'no-such-file.txt'])->assertFailed();
        $this->artisan('knowledge:add', ['bot' => $bot->id, 'path' => base_path('composer.json')])->assertFailed();
        $this->artisan('knowledge:add', ['bot' => 999, 'path' => base_path('README.md')])->assertFailed();

        $this->assertSame(0, KnowledgeDocument::count());
    }

    private function document(Bot $bot, string $title, string $content): KnowledgeDocument
    {
        $document = KnowledgeDocument::create([
            'workspace_id' => $bot->workspace_id, 'bot_id' => $bot->id, 'title' => $title, 'content' => $content,
        ]);

        app(Indexer::class)->index($document);

        return $document;
    }

    private function shared(Workspace $workspace, string $title, string $content): void
    {
        $document = KnowledgeDocument::create(['workspace_id' => $workspace->id, 'title' => $title, 'content' => $content]);

        app(Indexer::class)->index($document);
    }
}
