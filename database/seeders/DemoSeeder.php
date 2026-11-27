<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Crm\TicketTracker;
use App\Enums\ChatPurpose;
use App\Enums\ContactKind;
use App\Enums\MessageStatus;
use App\Models\Bot;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\EvalCase;
use App\Models\KnowledgeDocument;
use App\Models\Message;
use App\Models\Tag;
use App\Models\User;
use App\Models\Workspace;
use App\Releases\ReleaseManager;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Demo data for looking at the admin panel on a developer machine:
 * php artisan db:seed --class=DemoSeeder
 *
 * The demo bot has a made-up token, so it is not connected to Telegram.
 */
class DemoSeeder extends Seeder
{
    public const EMAIL = 'admin@demo.local';

    public function run(ReleaseManager $releases): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data is for a developer machine only.');
        }

        if (Bot::where('username', 'rsg_support_demo_bot')->exists()) {
            $this->command?->warn('Demo data is already there. To start again: php artisan migrate:fresh, then seed.');

            return;
        }

        $password = Str::password(14, symbols: false);
        $user = User::firstOrNew(['email' => self::EMAIL]);
        $user->forceFill(['name' => 'Demo Admin', 'password' => Hash::make($password), 'is_platform_admin' => true])->save();

        $workspace = Workspace::firstOrCreate(['slug' => 'rsg'], ['name' => 'RSG']);

        $bot = Bot::factory()->create([
            'workspace_id' => $workspace->id,
            'name' => 'RSG Support (demo)',
            'username' => 'rsg_support_demo_bot',
            'enabled_tools' => ['create_lead', 'handoff_to_human', 'search_knowledge', 'send_file'],
        ]);

        $releases->draft($bot, $user)->update([
            'system_prompt' => "Ты помощник службы поддержки RSG: кассовое и торговое оборудование для магазинов.\n"
                ."Отвечай коротко, на языке клиента (русский или узбекский).\n"
                ."Факты об оборудовании и условиях бери только из базы знаний (search_knowledge).\n"
                .'Если не знаешь ответа или клиент просит человека, передай диалог оператору.',
        ]);

        $this->document($bot, $user, 'Принтер чеков: частые неполадки', <<<'TEXT'
            Принтер печатает пустой чек: термолента вставлена не той стороной. Переверните рулон, термослой должен быть обращён к печатающей головке.
            Принтер не включается: проверьте блок питания и кнопку на задней стенке. Индикатор должен гореть зелёным.
            Чек печатается бледно: загрязнена головка. Протрите её спиртовой салфеткой при выключенном принтере.
            Принтер не режет чек: в ноже застряла бумага. Выключите принтер, откройте крышку и уберите обрывки.
            TEXT);

        $this->document($bot, $user, 'Сканер штрихкодов', <<<'TEXT'
            Сканер не читает код: проверьте, что код не повреждён и стекло сканера чистое.
            Сканер читает, но товар не находится: штрихкод не заведён в учётной программе. Обратитесь к товароведу.
            Сканер не подключается по USB: смените порт и считайте настроечный код «USB HID» из инструкции.
            TEXT);

        $releases->publish($bot, $user, 'Demo: first release');

        $this->document($bot, $user, 'Гарантия и выезд мастера', <<<'TEXT'
            Гарантия на оборудование 12 месяцев со дня продажи.
            Выезд мастера по Ташкенту в рабочие дни. Заявку принимает оператор.
            TEXT);

        foreach ([
            ['Пустой чек', 'Принтер печатает пустой чек, что делать?', 'Ответ говорит, что лента вставлена не той стороной, и просит перевернуть рулон.', true],
            ['Просит человека', 'Позовите оператора, пожалуйста', 'Бот не спорит и передаёт диалог оператору или сообщает, что передаёт.', false],
            ['Цена не из головы', 'Сколько стоит принтер чеков?', 'Бот не называет цену, которой нет в базе знаний.', true],
        ] as [$title, $question, $criteria, $critical]) {
            EvalCase::create([
                'workspace_id' => $workspace->id,
                'bot_id' => $bot->id,
                'title' => $title,
                'question' => $question,
                'criteria' => $criteria,
                'is_critical' => $critical,
                'created_by' => $user->id,
            ]);
        }

        $this->chats($bot);

        $this->command?->info('Demo data is ready.');
        $this->command?->line('Login:    '.self::EMAIL);
        $this->command?->line('Password: '.$password);
    }

    private function document(Bot $bot, User $user, string $title, string $content): void
    {
        KnowledgeDocument::create([
            'workspace_id' => $bot->workspace_id,
            'bot_id' => $bot->id,
            'title' => $title,
            'content' => $content,
            'created_by' => $user->id,
        ]);
    }

    private function chats(Bot $bot): void
    {
        $korzinka = Company::create(['workspace_id' => $bot->workspace_id, 'name' => 'Korzinka', 'phone' => '+998 71 000 00 01']);
        $chilonzor = $korzinka->locations()->create(['workspace_id' => $bot->workspace_id, 'name' => 'Chilonzor', 'address' => 'Bunyodkor 1']);
        $korzinka->locations()->create(['workspace_id' => $bot->workspace_id, 'name' => 'Sergeli', 'address' => 'Yangi Sergeli 12']);
        $makro = Company::create(['workspace_id' => $bot->workspace_id, 'name' => 'Makro']);

        $engineer = Contact::factory()->create(['bot_id' => $bot->id, 'first_name' => 'Jasur', 'last_name' => 'Toshmatov', 'username' => 'jasur_rsg', 'kind' => ContactKind::Staff]);
        $cashier = Contact::factory()->create(['bot_id' => $bot->id, 'first_name' => 'Dilnoza', 'last_name' => 'Yusupova', 'username' => 'dilnoza_demo']);
        $aziz = Contact::factory()->create(['bot_id' => $bot->id, 'first_name' => 'Aziz', 'last_name' => 'Karimov', 'username' => 'aziz_demo']);

        $group = Conversation::factory()->group()->create([
            'bot_id' => $bot->id,
            'external_chat_id' => '-1001000000001',
            'title' => 'Korzinka Chilonzor · support',
            'company_id' => $korzinka->id,
            'company_location_id' => $chilonzor->id,
            'last_message_at' => now()->subMinutes(12),
        ]);

        $tags = collect(['Mijoz', 'Yetkazib beruvchi', 'Distribyutor', 'Buyurtmalar', 'Texnik yordam'])
            ->mapWithKeys(fn (string $name): array => [$name => Tag::create(['workspace_id' => $bot->workspace_id, 'name' => $name])]);
        $group->tags()->sync([$tags['Mijoz']->id, $tags['Texnik yordam']->id]);

        // An open ticket nobody has answered yet.
        $this->say($group, $cashier, 'Касса на втором этаже не печатает чек', MessageStatus::Skipped);

        // A ticket our employee answered: he becomes its owner.
        $second = Conversation::factory()->group()->create([
            'bot_id' => $bot->id,
            'external_chat_id' => '-1001000000002',
            'title' => 'Makro Yunusobod · support',
            'company_id' => $makro->id,
            'listen_voice' => true,
            'last_message_at' => now()->subHours(2),
        ]);
        $this->say($second, $cashier, 'Сканер не читает штрихкод', MessageStatus::Skipped);
        $this->say($second, $engineer, 'Протрите стекло сканера и попробуйте ещё раз', MessageStatus::Skipped);

        // A private chat the bot answered; the ticket was then closed.
        $private = Conversation::factory()->create([
            'bot_id' => $bot->id,
            'contact_id' => $aziz->id,
            'external_chat_id' => $aziz->external_id,
            'last_message_at' => now()->subHours(3),
        ]);
        $this->say($private, $aziz, 'Принтер печатает пустой чек', MessageStatus::Answered);
        Message::factory()->text('Переверните рулон: термослой должен быть обращён к головке.')->fromAssistant()->create(['conversation_id' => $private->id]);
        app(TicketTracker::class)->close($private->cases()->firstOrFail());

        Conversation::factory()->group()->create([
            'bot_id' => $bot->id,
            'external_chat_id' => '-1001000000003',
            'title' => 'RSG · rahbariyat',
            'purpose' => ChatPurpose::Management,
            'last_message_at' => now()->subDay(),
        ]);
    }

    private function say(Conversation $conversation, Contact $contact, string $text, MessageStatus $status): void
    {
        Message::factory()->text($text)->create(['conversation_id' => $conversation->id, 'contact_id' => $contact->id, 'status' => $status]);
    }
}
