// The public website. Every page stays readable without this file.

// Menus of the header: one open at a time, closed with Escape or a press elsewhere.
const menus = [...document.querySelectorAll('[data-menu]')];
const toggle = (button, open) => {
    button.setAttribute('aria-expanded', open);
    document.getElementById(button.getAttribute('aria-controls')).hidden = !open;
};
const closeMenus = (except) => menus.filter((button) => button !== except).forEach((button) => toggle(button, false));
menus.forEach((button) => button.addEventListener('click', () => {
    closeMenus(button);
    toggle(button, button.getAttribute('aria-expanded') !== 'true');
}));
document.addEventListener('keydown', (event) => {
    const open = menus.find((button) => button.getAttribute('aria-expanded') === 'true');
    if (event.key !== 'Escape' || !open) return;
    closeMenus();
    open.focus();
});
document.addEventListener('focusin', (event) => {
    if (!event.target.closest('[data-menu-area]')) closeMenus();
});

document.addEventListener('click', (event) => {
    const { target } = event;
    if (!target.closest('[data-menu-area]') || target.closest('[data-menu-area] a')) closeMenus();
    const open = target.closest('[data-open]');
    if (open) document.getElementById(open.dataset.open).showModal();
    // A link of the phone menu leads to a part of this page, so the menu must close too.
    if (target.closest('[data-close], dialog a') || target.matches('dialog')) target.closest('dialog').close();

    const reply = target.closest('[data-reply]');
    if (reply) answer(reply);
    const again = target.closest('[data-again]');
    if (again) {
        const chat = again.closest('[data-chat]');
        chat.querySelector('[data-choices]').hidden = false;
        chat.querySelector('[data-answer]').hidden = true;
        chat.querySelector('[data-reply]').focus();
    }
});

function answer(reply) {
    const chat = reply.closest('[data-chat]');
    const said = chat.querySelector('[data-said]');
    // Silence or the courier's news is not something the customer writes.
    said.hidden = reply.dataset.event === '1';
    said.textContent = reply.textContent.trim();
    chat.querySelector('[data-done]').textContent = reply.dataset.reply;
    chat.querySelector('[data-choices]').hidden = true;
    chat.querySelector('[data-answer]').hidden = false;
    chat.querySelector('[data-again]').focus({ preventScroll: true });
}

// Tabs, with the arrow keys
document.querySelectorAll('[role=tablist]').forEach((list) => {
    const tabs = [...list.querySelectorAll('[role=tab]')];
    const choose = (chosen) => tabs.forEach((tab) => {
        const on = tab === chosen;
        tab.setAttribute('aria-selected', on);
        tab.tabIndex = on ? 0 : -1;
        document.getElementById(tab.getAttribute('aria-controls')).hidden = !on;
    });
    tabs.forEach((tab, i) => {
        tab.addEventListener('click', () => choose(tab));
        tab.addEventListener('keydown', (event) => {
            const next = { ArrowRight: i + 1, ArrowDown: i + 1, ArrowLeft: i - 1, ArrowUp: i - 1, Home: 0, End: -1 }[event.key];
            if (next === undefined) return;
            event.preventDefault();
            const tab = tabs.at(next % tabs.length);
            choose(tab);
            tab.focus();
        });
    });
});

// The table of packs: everything, or only what differs
const filter = document.querySelector('[data-filter]');
if (filter) {
    filter.hidden = false;
    filter.addEventListener('click', ({ target }) => {
        const chosen = target.closest('[data-view]');
        if (!chosen) return;
        filter.querySelectorAll('[data-view]').forEach((button) => button.setAttribute('aria-pressed', button === chosen));
        document.querySelectorAll('[data-same]').forEach((row) => (row.hidden = chosen.dataset.view === 'differences'));
    });
}

// A link to a question opens it
const openQuestion = () => {
    const question = location.hash.length > 1 && document.getElementById(location.hash.slice(1));
    if (question instanceof HTMLDetailsElement) question.open = true;
};
window.addEventListener('hashchange', openQuestion);
document.addEventListener('click', (event) => {
    if (event.target.closest('a[href^="#"]')) setTimeout(openQuestion);
});
openQuestion();

// Parts below the screen rise gently the first time they are seen
if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const watch = new IntersectionObserver((entries) => entries.filter((entry) => entry.isIntersecting).forEach(({ target }) => {
        target.classList.add('seen');
        watch.unobserve(target);
    }), { rootMargin: '0px 0px -8% 0px' });
    document.querySelectorAll('[data-rise]').forEach((part) => {
        if (part.getBoundingClientRect().top < innerHeight) return;
        part.classList.add('rise');
        watch.observe(part);
    });
}
