{{-- Development only: see routes/web.php. --}}
@php($part = 'text-title mb-4 font-semibold tracking-tight')
<x-layout nav :title="__('gallery.title')">
    <x-heading :title="__('gallery.title')" :intro="__('gallery.intro')" />

    <section>
        <h2 class="{{ $part }}">{{ __('gallery.colors') }}</h2>
        <ul class="grid grid-cols-3 gap-2 sm:grid-cols-6">
            @foreach (['bg-ink text-white', 'bg-brand text-white', 'bg-wait text-white', 'bg-ok text-white', 'bg-bad text-white', 'bg-card text-ink border border-line', 'bg-page text-soft border border-line', 'bg-brand-pale text-brand-dark', 'bg-wait-pale text-wait', 'bg-ok-pale text-ok', 'bg-bad-pale text-bad', 'bg-card text-soft border border-line'] as $color)
                <li class="rounded-control text-lead flex h-16 items-center justify-center font-semibold {{ $color }}">Aa</li>
            @endforeach
        </ul>
    </section>

    <section>
        <h2 class="{{ $part }}">{{ __('gallery.texts') }}</h2>
        <x-card class="flex flex-col gap-3">
            @foreach (['display' => 'text-display font-bold tracking-tight', 'title' => 'text-title font-semibold tracking-tight', 'lead' => 'text-lead font-semibold', 'body' => 'text-body', 'small' => 'text-small text-soft'] as $key => $class)
                <p class="{{ $class }}">{{ __("gallery.text_sizes.$key") }}</p>
            @endforeach
        </x-card>
    </section>

    <section>
        <h2 class="{{ $part }}">{{ __('gallery.buttons') }}</h2>
        <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
            <x-button>{{ __('gallery.main') }}</x-button>
            <x-button variant="second">{{ __('gallery.second') }}</x-button>
            <x-button disabled>{{ __('gallery.disabled') }}</x-button>
            <x-button variant="quiet">{{ __('gallery.quiet') }}</x-button>
        </div>
    </section>

    <section>
        <h2 class="{{ $part }}">{{ __('gallery.inputs') }}</h2>
        <x-card class="grid gap-5 sm:grid-cols-2">
            <x-input name="g-city" :label="__('gallery.input_city')" value="Casablanca" />
            <x-input name="g-phone" :label="__('gallery.input_phone')" :help="__('gallery.input_phone_help')" type="tel" />
            <x-input name="g-wrong" :label="__('gallery.input_phone')" value="123" :error="__('validation.custom.shopPhone.regex')" type="tel" />
            <x-select name="g-company" :label="__('gallery.input_company')" :options="['1' => 'Livreur 1', '2' => 'Livreur 2']" />
            <x-copy name="g-copy" :label="__('setup.store.address')" value="https://exemple.ma/boutique" />
        </x-card>
        <fieldset class="mt-3 grid gap-3 sm:grid-cols-2">
            <legend class="sr-only">{{ __('gallery.inputs') }}</legend>
            <x-choice name="g-choice" value="1" checked :title="__('gallery.choice_1')" :mark="__('setup.automation.advised')">{{ __('gallery.choice_1_text') }}</x-choice>
            <x-choice name="g-choice" value="2" :title="__('gallery.choice_2')">{{ __('gallery.choice_2_text') }}</x-choice>
        </fieldset>
    </section>

    <section>
        <h2 class="{{ $part }}">{{ __('gallery.statuses') }}</h2>
        <x-card class="flex flex-wrap gap-2">
            @foreach (App\Enums\OrderStatus::cases() as $status)
                <x-status :status="$status" />
            @endforeach
            <x-test-mark />
        </x-card>
    </section>

    <section>
        <h2 class="{{ $part }}">{{ __('gallery.journey') }}</h2>
        <div class="grid items-start gap-3 lg:grid-cols-2">
            <x-card>
                <x-journey>
                    @foreach (['done', 'done', 'current', 'next'] as $i => $state)
                        <x-journey.stop :state="$state" :title="__('gallery.stops.'.$i.'.0')" :time="['14:02', '14:10', '16:45', null][$i]" :icon="['inbox', null, 'truck', 'home'][$i]">{{ __("gallery.stops.$i.1") }}</x-journey.stop>
                    @endforeach
                </x-journey>
            </x-card>
            <x-card>
                <x-journey>
                    <x-journey.stop :title="__('gallery.problem_stops.0.0')" time="09:20" icon="inbox">{{ __('gallery.problem_stops.0.1') }}</x-journey.stop>
                    <x-journey.stop state="problem" :title="__('gallery.problem_stops.1.0')" time="09:31">{{ __('gallery.problem_stops.1.1') }}</x-journey.stop>
                    <x-journey.stop state="next" :title="__('gallery.problem_stops.2.0')" icon="truck" />
                    <x-journey.stop state="skipped" :title="__('gallery.problem_stops.3.0')">{{ __('gallery.problem_stops.3.1') }}</x-journey.stop>
                </x-journey>
            </x-card>
            <x-card>
                {{-- Every way an order can stand, on one line --}}
                <div class="flex flex-col gap-5">
                    @foreach (['received' => 0, 'shipped' => 2, 'delivered' => 4, 'cancelled' => 0, 'refused' => 3, 'returned' => 4] as $status => $reached)
                        <x-journey.line :order="(new App\Models\Order)->forceFill(['status' => $status, 'created_at' => now(), ...array_fill_keys(array_slice(['confirmed_at', 'shipped_at', 'out_for_delivery_at', 'delivered_at'], 0, $reached), now())])" />
                    @endforeach
                </div>
            </x-card>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-figure :label="__('figures.rates.delivery.0')" :value="__('figures.percent', ['value' => 80])">{{ __('figures.rates.delivery.1') }}</x-figure>
                <x-figure :label="__('figures.rates.return.0')">{{ __('figures.rates.return.1') }}</x-figure>
                <x-results class="sm:col-span-2" :title="__('figures.by.company')" :rows="[['Livreur Démo A', [__('figures.columns.parcels') => 12, __('figures.columns.delivery') => __('figures.percent', ['value' => 80]), __('figures.columns.time') => null]]]" />
            </div>
        </div>
    </section>

    <section>
        <h2 class="{{ $part }}">{{ __('gallery.steps') }}</h2>
        <x-card class="sm:max-w-lg"><x-steps :label="__('setup.title')" :names="__('setup.steps')" :current="3" :reached="4" :done="[1, 2]" /></x-card>
    </section>

    <section>
        <h2 class="{{ $part }}">{{ __('gallery.choices') }}</h2>
        <div class="grid items-start gap-3 lg:grid-cols-2">
            <x-card>
                <x-switch :on="true" :label="__('automations.confirm_ship.name')" />
                <x-switch :on="false" :label="__('automations.thanks.name')" />
                <div class="mt-4 flex flex-col gap-2">
                    <x-option name="g-one" value="1" checked :note="__('editor.wait_yes_note')">{{ __('editor.wait_yes') }}</x-option>
                    <x-option name="g-one" value="0">{{ __('editor.wait_no') }}</x-option>
                    <x-option type="checkbox" name="g-many" value="1">{{ __('orders.status.to_call') }}</x-option>
                </div>
            </x-card>
            <x-card><x-shortcut icon="truck" href="#content" :title="__('pages.home.functions.delivery.courier.0')" :test="true">{{ __('pages.home.functions.delivery.courier.1') }}</x-shortcut></x-card>
            <x-card><x-textarea name="g-text" :label="__('editor.text.send_message')" :words="array_values(App\Automations\Words::all())" :words-label="__('editor.words_label')" /></x-card>
        </div>
    </section>

    <section>
        <h2 class="{{ $part }}">{{ __('gallery.phone') }}</h2>
        <div class="grid gap-3 lg:grid-cols-2">
            <x-phone shop="Boutique Essai" :label="__('gallery.phone')" :buttons="[__('messages.yes'), __('messages.no'), __('messages.call')]">{{ __('gallery.phone_text') }}</x-phone>
        </div>
    </section>

    <section>
        <h2 class="{{ $part }}">{{ __('gallery.messages') }}</h2>
        <div class="grid gap-3 lg:grid-cols-2">
            <x-message :title="__('gallery.success')">{{ __('gallery.success_text') }}</x-message>
            <x-message tone="bad" :title="__('gallery.error')">{{ __('gallery.error_text') }}</x-message>
        </div>
    </section>

    <section>
        <h2 class="{{ $part }}">{{ __('gallery.confirm') }}</h2>
        <x-button variant="second" data-open="g-confirm">{{ __('gallery.confirm_open') }}</x-button>
        <x-confirm id="g-confirm" :title="__('gallery.confirm_title')" :text="__('gallery.confirm_text')" :cancel="__('gallery.confirm_keep')">
            <x-button variant="danger" class="sm:min-w-0!" data-close>{{ __('gallery.confirm_yes') }}</x-button>
        </x-confirm>
    </section>

    <section>
        <h2 class="{{ $part }}">{{ __('gallery.loading') }}</h2>
        <x-card><x-loading :text="__('gallery.loading_text')" /></x-card>
    </section>

    <section>
        <h2 class="{{ $part }}">{{ __('gallery.empty') }}</h2>
        <x-empty icon="route" :title="__('pages.orders.empty_title')" :text="__('pages.orders.empty_text')">
            <x-button>{{ __('pages.orders.connect') }}</x-button>
        </x-empty>
    </section>
</x-layout>
