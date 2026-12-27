// The clipboard needs HTTPS, so older phones and local addresses use the second way.
window.copyText = async (input) => {
    try {
        await navigator.clipboard.writeText(input.value);
    } catch {
        input.select();
        document.execCommand('copy');
    }
};

// Confirmation windows. <dialog> itself keeps the focus inside and closes with Escape.
document.addEventListener('click', (event) => {
    const open = event.target.closest('[data-open]');
    if (open) document.getElementById(open.dataset.open)?.showModal();
    // A press outside the window lands on the <dialog> itself.
    if (event.target.closest('[data-close]') || event.target.matches('dialog')) event.target.closest('dialog')?.close();
});

// The editor's small window. The server fills it in, then says when to show it.
const panel = () => document.getElementById('panel');
const focusPart = (part) => setTimeout(() => (document.querySelector(`[data-part="${part}"]`) ?? document.getElementById(part))?.focus());
window.addEventListener('panel-open', () => {
    if (!panel().open) panel().showModal();
    panel().scrollTop = 0;
    document.getElementById('panel-title').focus();
});
window.addEventListener('panel-close', (event) => {
    panel().dataset.next = event.detail.focus;
    panel().close();
});
window.addEventListener('focus-on', (event) => focusPart(event.detail.on));
window.addEventListener('step-moved', ({ detail: { step, by } }) => setTimeout(() => {
    const button = (way) => document.querySelector(`[data-move="${step}:${way}"]:enabled`);
    (button(by) ?? button(-by))?.focus();
}));
document.addEventListener('close', (event) => {
    if (event.target.id !== 'panel') return;
    focusPart(event.target.dataset.next ?? event.target.querySelector('[data-panel]').dataset.panel);
    delete event.target.dataset.next;
}, true);

// Adds a word such as [montant] where the cursor is.
document.addEventListener('click', (event) => {
    const word = event.target.closest('[data-word]');
    if (!word) return;
    const field = document.getElementById(word.dataset.into);
    field.setRangeText(word.dataset.word, field.selectionStart, field.selectionEnd, 'end');
    field.dispatchEvent(new Event('input', { bubbles: true }));
    field.focus();
});

// Livewire would show its own English pop-up, or a raw error page.
const showProblem = (name) => {
    const box = document.getElementById('problem');
    box.querySelectorAll('[data-problem]').forEach((text) => (text.hidden = text.dataset.problem !== name));
    if (!box.open) box.showModal();
};
document.addEventListener('livewire:init', () => {
    window.Livewire.interceptRequest(({ onError, onFailure }) => {
        onError(({ response, preventDefault }) => {
            preventDefault();
            showProblem({ 419: 'expired', 401: 'expired', 429: 'busy' }[response.status] ?? 'server');
        });
        onFailure(() => showProblem('offline'));
    });
});
