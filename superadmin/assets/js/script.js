document.addEventListener('DOMContentLoaded', () => {
    // --- Effect for UI elements (Header and Cards) ---
    // This tracks the mouse relative to each element's box.
    const uiElements = document.querySelectorAll('.glass-ui-header, .card');
    uiElements.forEach(element => {
        element.addEventListener('mousemove', (e) => {
            const rect = element.getBoundingClientRect();
            const x = e.clientX - rect.left;
            const y = e.clientY - rect.top;
            element.style.setProperty('--x', `${x}px`);
            element.style.setProperty('--y', `${y}px`);
        });
    });

    // --- Effect for the main page background ---
    // This tracks the mouse relative to the entire viewport.
    const body = document.querySelector('body');
    body.addEventListener('mousemove', (e) => {
        // We use different CSS variables to allow for separate styling.
        const x = e.clientX;
        const y = e.clientY;
        body.style.setProperty('--body-x', `${x}px`);
        body.style.setProperty('--body-y', `${y}px`);
    });
});
