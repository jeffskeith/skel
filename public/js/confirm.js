'use strict';

document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)) {
        return;
    }

    const cancel = event.target.closest('[data-confirm-cancel]');
    if (cancel) {
        cancel.closest('dialog')?.close();
        return;
    }

    const trigger = event.target.closest('a[data-confirm-dialog]');
    if (!trigger || trigger.origin !== window.location.origin || event.defaultPrevented || event.button !== 0
        || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }

    const dialog = document.getElementById(trigger.dataset.confirmDialog);
    const form = dialog?.querySelector('form');
    if (typeof dialog?.showModal !== 'function' || !form) {
        return;
    }

    form.action = trigger.href;
    const item = dialog.querySelector('[data-confirm-target]');
    if (item) {
        item.textContent = trigger.dataset.confirmItem ?? '';
        item.hidden = item.textContent === '';
    }
    dialog.showModal();
    event.preventDefault();
});
