<?php

namespace Tests\Feature;

use App\Automations\Definition;
use App\Automations\Draft;
use App\Automations\Starters;
use App\Automations\Templates;
use App\Automations\Words;
use App\Enums\OrderEventType;
use App\Livewire\AutomationEditor;
use App\Models\Automation;
use App\Models\Order;
use App\Models\Seller;
use App\Support\Text;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class MessageEditorTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seller = Seller::factory()->create(['shop_name' => 'Boutique Essai'])->fresh();
        $this->actingAs($this->seller);
    }

    private function question(string $template = 'confirm_only'): Testable
    {
        $editor = Livewire::test(AutomationEditor::class, ['automation' => Draft::create('Mon essai', Templates::definition($template))->id]);

        return $editor->call('open', 'step.'.$editor->get('draft')['steps'][0]['id']);
    }

    public function test_words_are_readable_labels_and_the_preview_shows_the_result(): void
    {
        $editor = $this->question()->assertSee('data-word="[produit]"', false)->assertDontSee('data-word="[livreur]"', false)->assertSee(__('editor.message.after_parcel'))
            ->set('form.text', 'Bonjour [nom du client], [produit] à [montant] pour [ville] ?')
            ->assertSee('Bonjour Client Essai, Écouteurs sans fil à '.__('orders.amount', ['total' => '249,00']).' pour Rabat ?');
        $this->assertStringNotContainsString('{', $editor->get('form')['text']);
        $this->assertSame('Bonjour {client}, {produit} à {total} pour {ville} ?', Automation::sole()->draft['steps'][0]['text']);

        // The parcel comes after this question
        $this->question('confirm_ship')->assertDontSee('data-word="[numéro de suivi]"', false);
        $this->question('out_for_delivery')->assertSee('data-word="[livreur]"', false)->assertSee('data-word="[numéro de suivi]"', false)
            ->set('form.text', 'Avec [livreur] : [numéro de suivi]')->assertSee('Avec notre livreur : AB123456');
        $this->seller->update(['courier' => 'demo_a']);
        $this->question('out_for_delivery')->set('form.text', 'Avec [livreur]')->assertSee('Avec Livreur Démo A');
    }

    public function test_nothing_missing_leaves_a_gap_or_a_visible_word(): void
    {
        $every = implode(' | ', Definition::PLACEHOLDERS);
        foreach ([[], ['customer_name' => '  ', 'number' => '-', 'city' => '', 'total' => null, 'items' => [['name' => ' ']], 'tracking_number' => '']] as $values) {
            $order = (new Order($values + ['items' => []]))->setRelation('seller', new Seller)->setRelation('parcel', null);
            foreach ([$every => 'messages.missing', "السلام $every" => 'darija.missing'] as $text => $words) {
                $filled = explode(' | ', str_replace('السلام ', '', Text::fill($text, $order)));
                $this->assertSame(array_map(fn ($word) => __($words)[trim($word, '{}')], Definition::PLACEHOLDERS), $filled);
            }
            $this->assertDoesNotMatchRegularExpression('/[{}\[\]]|\|\s*\||messages\./', Text::fill($every, $order, forSeller: true));
        }
        $this->assertSame('A x2, B, C +2', Text::products([['name' => 'A', 'quantity' => 2], ['name' => 'B'], ['name' => ''], ['name' => 'C'], ['name' => 'D'], ['name' => 'E']]));
    }

    public function test_every_starter_is_a_valid_text_in_french_and_in_darija_marked_for_review(): void
    {
        foreach (OrderEventType::cases() as $event) {
            foreach (['ask', 'send_message'] as $do) {
                $starters = Starters::for($do, $event);
                $this->assertSame(['darija', 'french'], collect($starters)->pluck('language')->unique()->sort()->values()->all());
                foreach ($starters as $starter) {
                    $this->assertSame($starter['language'] === 'darija', $starter['review']);
                    $this->assertSame($starter['language'] === 'darija' ? 1 : 0, preg_match('/\p{Arabic}/u', $starter['text']));
                    $this->assertDoesNotMatchRegularExpression('/messages\.|darija\./', $starter['text'].implode($starter['buttons']));
                    $step = $do === 'ask' ? ['do' => $do, 'text' => $starter['text'], 'wait_for_answer' => true] + $starter['buttons'] : ['do' => $do, 'text' => $starter['text']];
                    $problems = Definition::problems(['start' => ['event' => $do === 'ask' ? 'order_received' : $event->value] + ($do !== 'ask' && $event === OrderEventType::NoAnswer ? ['after_minutes' => 60] : []), 'steps' => [$step]]);
                    $this->assertSame([], $problems);
                }
            }
        }
        $this->question()->assertSee(__('editor.message.review'))->assertSee(__('editor.message.review_text'));
    }

    public function test_a_starter_replaces_the_text_and_can_be_taken_back(): void
    {
        $editor = $this->question()->set('form.text', 'Mon texte à moi')->set('form.yes', 'Ok')->call('useStarter', 1);
        $this->assertSame([Words::show(__('darija.confirm')), __('darija.yes'), ''], [$editor->get('form')['text'], $editor->get('form')['yes'], $editor->get('form')['call']]);
        $this->assertSame(__('darija.confirm'), Automation::sole()->draft['steps'][0]['text']);
        $editor->call('useStarter', 0)->call('undoStarter')->assertDontSee(__('editor.message.undo'));
        $this->assertSame(['Mon texte à moi', 'Ok'], [$editor->get('form')['text'], $editor->get('form')['yes']]);
        $this->assertSame('Mon texte à moi', Automation::sole()->draft['steps'][0]['text']);
        $editor->call('useStarter', 99)->assertNotFound();
    }

    public function test_the_other_buttons_are_optional_and_disappear_when_emptied(): void
    {
        $editor = $this->question();
        $this->assertSame(__('messages.change'), $editor->get('draft')['steps'][0]['change']);
        $this->assertSame(3, substr_count($editor->html(), 'data-preview-button'));
        $editor->set('form.change', __('messages.yes'))->assertSee(__('automations.errors.same_buttons'))->set('form.change', '');
        $this->assertArrayNotHasKey('change', $editor->get('draft')['steps'][0]);
        $this->assertArrayNotHasKey('call', $editor->get('draft')['steps'][0]);
        $editor->set('form.call', 'Appelez-moi')->assertSeeHtml('data-preview-button');
        $this->assertSame('Appelez-moi', Automation::sole()->draft['steps'][0]['call']);
        $this->assertSame(3, substr_count($editor->html(), 'data-preview-button'));
        $editor->set('form.call', __('messages.no'))->assertSee(__('automations.errors.same_buttons'))->set('form.call', ' ');
        $this->assertArrayNotHasKey('call', $editor->get('draft')['steps'][0]);
        $this->assertSame(2, substr_count($editor->html(), 'data-preview-button'));
    }

    public function test_the_limit_is_the_one_of_the_counter(): void
    {
        // [nom du client] counts for 15, as the seller sees it
        $fits = str_repeat('a', 985).'[nom du client]';
        $this->question()->set('form.text', $fits)->assertDontSee(__('automations.errors.long_text'))->assertSeeHtml('>1000</span>')
            ->set('form.text', "a$fits")->assertSee(__('automations.errors.long_text'))->assertSeeHtml('>1001</span>')
            ->set('form.text', 'Bonjour {prenom}')->assertSee(__('automations.errors.placeholder'));
    }
}
