<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Crm\ClientEquipment;
use App\Crm\TicketSorter;
use App\Enums\ChatPurpose;
use App\Enums\KnowledgeKind;
use App\Livewire\Panel\Clients\Form as ClientForm;
use App\Livewire\Panel\Knowledge\Form as KnowledgeForm;
use App\Livewire\Panel\Products\Index as ProductIndex;
use App\Models\Bot;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\KnowledgeDocument;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

/**
 * The catalogue of products, the products a client has, and knowledge marked by product.
 */
class ProductsTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private Bot $bot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
    }

    public function test_an_admin_keeps_the_catalogue_and_others_only_read_it(): void
    {
        $foreign = Product::create(['workspace_id' => Bot::factory()->create()->workspace_id, 'name' => 'Foreign scale']);

        $this->actingAs($this->member('admin'));
        $this->get('/panel/products')->assertOk()->assertSee('Add a product')->assertSee('No products yet.');

        Livewire::test(ProductIndex::class)
            ->call('add')
            ->call('save')
            ->assertHasErrors('name')
            ->set('name', '  CAS   scale ')
            ->set('editCategory', 'scale')
            ->set('model', 'CL5200')
            ->set('description', 'Label printing scale.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Saved');

        $product = Product::where('workspace_id', $this->bot->workspace_id)->sole();
        $this->assertSame('CAS scale', $product->name);
        $this->assertSame('CAS scale · CL5200', $product->fullName());
        $this->assertSame('scale', $product->category->value);

        Livewire::test(ProductIndex::class)->call('edit', $product->id)->set('isActive', false)->call('save')->assertHasNoErrors();
        $this->assertFalse($product->fresh()->is_active);
        $this->get('/panel/products')->assertSee('Switched off')->assertDontSee('Foreign scale');

        Livewire::test(ProductIndex::class)->call('edit', $foreign->id)->assertNotFound();

        foreach (['ceo', 'operator'] as $role) {
            $this->actingAs($this->member($role));
            $this->get('/panel/products')->assertOk()->assertSee('CAS scale')->assertDontSee('Add a product');
            Livewire::test(ProductIndex::class)->call('add')->assertForbidden();
            Livewire::test(ProductIndex::class)->call('edit', $product->id)->assertForbidden();
        }
    }

    public function test_a_client_gets_products_of_the_catalogue_with_quantity_and_location(): void
    {
        $scale = Product::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'CAS scale', 'category' => 'scale', 'model' => 'CL5200']);
        $scanner = Product::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Zebra scanner', 'category' => 'scanner']);
        $old = Product::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Old printer', 'category' => 'printer', 'is_active' => false]);
        $foreign = Product::create(['workspace_id' => Bot::factory()->create()->workspace_id, 'name' => 'Foreign scale']);

        $this->actingAs($this->member('admin'));

        Livewire::test(ClientForm::class)
            ->assertSee('Products the client has')
            ->set('name', 'Korzinka')
            ->call('addLocation')
            ->set('locations.0.name', 'Chilonzor')
            ->call('addLocation')
            ->set('locations.1.name', 'Sergeli')
            ->call('addProduct')
            ->assertSee('CAS scale · CL5200')
            ->assertDontSee('Old printer')
            ->assertDontSee('Foreign scale')
            ->set('products.0.product', (string) $scale->id)
            ->set('products.0.quantity', '4')
            ->set('products.0.location', '1')
            ->call('addProduct')
            ->set('products.1.product', (string) $scanner->id)
            ->set('products.1.quantity', '0')
            ->call('save')
            ->assertHasErrors('products.1.quantity')
            ->set('products.1.quantity', '12')
            ->call('save')
            ->assertHasNoErrors();

        $client = Company::where('name', 'Korzinka')->sole();
        $holdings = $client->products()->with(['product', 'location'])->orderBy('id')->get();
        $this->assertCount(2, $holdings);
        $this->assertSame([4, 'Sergeli'], [$holdings[0]->quantity, $holdings[0]->location->name]);
        $this->assertSame([12, null], [$holdings[1]->quantity, $holdings[1]->company_location_id]);

        $this->assertSame("CAS scale · CL5200 (scale), 4 pcs, Sergeli\nZebra scanner (scanner), 12 pcs", ClientEquipment::lines($client->id));

        // Removing the first shop: the product of the second one follows it; a product of another workspace is refused.
        Livewire::test(ClientForm::class, ['company' => $client->uuid])
            ->assertSet('products.0.location', '1')
            ->call('removeLocation', 0)
            ->assertSet('products.0.location', '0')
            ->call('removeProduct', 1)
            ->call('save')
            ->assertHasNoErrors();

        $left = $client->products()->with('location')->sole();
        $this->assertSame('Sergeli', $left->location->name);

        Livewire::test(ClientForm::class, ['company' => $client->uuid])
            ->set('products.0.product', (string) $foreign->id)
            ->call('save')
            ->assertHasErrors('products.0.product')
            ->set('products.0.product', (string) $old->id)
            ->call('save')
            ->assertHasErrors('products.0.product');

        $this->assertSame($scale->id, $client->products()->sole()->product_id);
    }

    public function test_a_knowledge_document_says_what_it_is_and_which_product_it_is_about(): void
    {
        $scale = Product::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'CAS scale', 'category' => 'scale']);
        $foreign = Product::create(['workspace_id' => Bot::factory()->create()->workspace_id, 'name' => 'Foreign scale']);

        $this->actingAs($this->member('admin'));

        Livewire::test(KnowledgeForm::class)
            ->set('bot', (string) $this->bot->id)
            ->set('title', 'CAS scale does not turn on')
            ->set('content', 'Signs: the screen stays dark. Cause: the fuse. What to do: replace the fuse.')
            ->set('kind', 'solution')
            ->assertSee('CAS scale')
            ->assertDontSee('Foreign scale')
            ->call('save')
            ->assertHasErrors('product')
            ->set('product', (string) $foreign->id)
            ->call('save')
            ->assertHasErrors('product')
            ->set('product', (string) $scale->id)
            ->call('save')
            ->assertHasNoErrors();

        $document = KnowledgeDocument::sole();
        $this->assertSame(KnowledgeKind::Solution, $document->kind);
        $this->assertSame($scale->id, $document->product_id);

        Livewire::test(KnowledgeForm::class, ['document' => $document->id])
            ->assertSet('kind', 'solution')
            ->assertSet('product', (string) $scale->id)
            ->set('kind', 'general')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(KnowledgeKind::General, $document->fresh()->kind);
        $this->assertNull($document->fresh()->product_id, 'General knowledge is about no product.');

        $this->get('/panel/products')->assertOk();
    }

    public function test_the_ticket_agent_is_told_what_the_client_has(): void
    {
        config(['bots.cases.auto_sort' => true, 'bots.cases.sort_quiet_seconds' => 0]);
        $this->fakeProviders([$this->claudeToolUse('sort_messages', ['tickets' => []])]);

        $client = Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Korzinka', 'auto_tickets' => true]);
        $scale = Product::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'CAS scale', 'category' => 'scale', 'model' => 'CL5200']);
        $client->products()->create(['workspace_id' => $client->workspace_id, 'product_id' => $scale->id, 'quantity' => 4]);
        Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '-500', 'purpose' => ChatPurpose::Client, 'company_id' => $client->id]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Тарози ёнмаяпти', 1, ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Korzinka']]));
        $this->travel(1)->minutes();
        app(TicketSorter::class)->sortWaiting();

        $this->assertStringContainsString("<client_equipment>\nCAS scale · CL5200 (scale), 4 pcs\n</client_equipment>", $this->claudeRequests()[0]['messages'][0]['content']);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $user->workspaces()->attach($this->bot->workspace_id, ['role' => $role]);

        return $user;
    }
}
