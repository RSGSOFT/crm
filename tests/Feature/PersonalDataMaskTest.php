<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Llm\Privacy\PersonalDataMask;
use App\Models\Bot;
use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

/**
 * Phone numbers and tax numbers are hidden from the model and put back in what it returns.
 */
class PersonalDataMaskTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    public function test_phones_and_tax_numbers_are_hidden_and_everything_else_is_left_alone(): void
    {
        $mask = new PersonalDataMask;

        $hidden = [
            'Qo‘ng‘iroq qiling: +998 90 123 45 67',
            'мой номер 998901234567, жду',
            'Тел. (90) 123-45-67',
            'telefon 901234567',
            'ИНН 305123456',
            'STIR: 305123456',
            'JSHSHIR 31234567890123',
            'паспорт 31234567890123',
            'Call +7 (495) 123-45-67',
        ];

        foreach ($hidden as $text) {
            // A new mask each time: one mask gives a number back in the form it first saw it.
            $mask = new PersonalDataMask;
            $masked = $mask->mask($text);

            $this->assertDoesNotMatchRegularExpression('/\d{4}/', (string) preg_replace('/\s|-|\(|\)/', '', $masked), $text);
            $this->assertMatchesRegularExpression('/\[(phone|inn)-[a-p]{8}\]/', $masked, $text);
            $this->assertSame($text, $mask->unmask($masked), 'The number comes back exactly as it was written.');
        }

        $kept = [
            'Narxi 950000000 so‘m',
            'Цена 15 000 000 сум, скидка 10%',
            'Заказ №123456789 от 25.11.2026',
            'Kassa 2, tarozi CL5200, 4 dona',
            'Aziz Karimov ertaga 2 ta tarozi olib boradi',
            'chat_id -1001234567890',
        ];

        foreach ($kept as $text) {
            $this->assertSame($text, $mask->mask($text));
        }

        // One number written in two ways is one placeholder, so the model can tell numbers apart.
        $this->assertSame($mask->mask('+998 90 123 45 67'), $mask->mask('998901234567'));
        $this->assertSame($mask->mask('+998 90 123 45 67'), $mask->mask('90 123 45 67'));
        $this->assertNotSame($mask->mask('+998 90 123 45 67'), $mask->mask('+998 90 123 45 68'));
        $this->assertSame('[phone-aaaaaaaa] is unknown', $mask->unmask('[phone-aaaaaaaa] is unknown'), 'A placeholder the model made up stays as it is.');
    }

    public function test_the_model_never_sees_the_number_but_the_lead_and_the_answer_get_it(): void
    {
        $placeholder = (new PersonalDataMask)->mask('+998 93 555 11 22');
        $bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot', 'enabled_tools' => ['create_lead']]);

        $this->fakeProviders([
            $this->claudeToolUse('create_lead', ['phone' => $placeholder, 'request' => 'Tarozi kerak']),
            $this->claudeText('Rahmat! Sizga '.$placeholder.' raqamiga qo‘ng‘iroq qilamiz.'),
        ]);

        $this->postUpdate($bot, $this->telegramUpdate('Tarozi kerak, raqamim +998 93 555 11 22, INN 305123456'));

        $sent = json_encode($this->claudeRequests(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('555 11 22', $sent);
        $this->assertStringNotContainsString('935551122', $sent);
        $this->assertStringNotContainsString('305123456', $sent);
        $this->assertStringContainsString($placeholder, $sent);

        $this->assertSame('+998935551122', Lead::sole()->phone, 'The tool received the real number.');
        $this->assertStringContainsString('+998 93 555 11 22', $this->telegramTexts()[0], 'The client reads the real number.');
        $this->assertStringNotContainsString('[phone-', $this->telegramTexts()[0]);

        // The second request of the same answer carries the tool call back to the model, hidden again.
        $this->assertStringNotContainsString('935551122', json_encode($this->claudeRequests()[1], JSON_UNESCAPED_UNICODE));
    }

    public function test_masking_can_be_switched_off(): void
    {
        config(['bots.privacy.mask' => false]);
        $bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
        $this->fakeProviders([$this->claudeText('Yozib oldim.')]);

        $this->postUpdate($bot, $this->telegramUpdate('Raqamim +998 93 555 11 22'));

        $this->assertStringContainsString('+998 93 555 11 22', json_encode($this->claudeRequests(), JSON_UNESCAPED_UNICODE));
    }
}
