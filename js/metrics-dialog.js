// Keep keyboard navigation inside the metrics controls, including at the tab boundaries.
document.querySelectorAll('dialog[data-metrics]').forEach(dialog => {
    dialog.addEventListener('keydown', event => {
        if (event.key !== 'Tab') return;
        const controls = [...dialog.querySelectorAll('button, select, input, a[href]')]
            .filter(control => !control.disabled && control.tabIndex >= 0 && control.getClientRects().length);
        const first = controls[0];
        const last = controls.at(-1);
        if (event.shiftKey ? event.target === first : event.target === last) {
            event.preventDefault();
            (event.shiftKey ? last : first).focus();
        }
    });
});
