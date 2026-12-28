{{-- A question the visitor can answer, and what MyFlow does then. Third value of a reply: it is an event, not words. --}}
@props(['chat'])
<div data-chat class="shadow-card rounded-card flex min-h-88 flex-1 flex-col bg-white p-4">
    <p class="border-line text-small flex items-center gap-2 border-b pb-3 font-semibold"><span aria-hidden="true" class="bg-mint-1 text-teal-dark flex size-7 items-center justify-center rounded-full"><x-icon name="message" class="size-4" /></span>{{ __('site.chats.shop') }}</p>
    <p class="bg-muted rounded-bubble mt-4 mr-6 rounded-tl-none px-3.5 py-2.5">{{ $chat['message'] }}</p>
    <div data-choices class="mt-auto flex flex-col gap-2 pt-4">
        @foreach ($chat['replies'] as $reply)
            <button type="button" data-reply="{{ $reply[1] }}" data-event="{{ isset($reply[2]) ? 1 : 0 }}" class="border-edge text-teal-dark hover:bg-mint-2 rounded-control min-h-11 border bg-white px-3 py-2 font-medium transition-colors">{{ $reply[0] }}</button>
        @endforeach
    </div>
    <div data-answer hidden class="flex flex-1 flex-col pt-3">
        <p data-said class="appear bg-dark rounded-bubble ml-auto max-w-4/5 rounded-br-none px-3.5 py-2.5 text-white"></p>
        <p role="status" class="appear text-teal-dark text-small mt-3 flex items-start gap-2 font-medium"><x-icon name="check" class="size-5" /><span data-done></span></p>
        <button type="button" data-again class="text-soft hover:text-ink text-small mt-auto min-h-11 self-start pr-3 font-medium underline underline-offset-4">{{ __('site.chats.again') }}</button>
    </div>
</div>
