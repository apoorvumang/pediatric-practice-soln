document.querySelectorAll('details button').forEach(button => {
    button.addEventListener('click', async () => {
        const report = button.previousElementSibling;
        try {
            await navigator.clipboard.writeText(report.value);
            button.textContent = 'Copied';
        } catch {
            report.select();
            button.textContent = 'Select Copy on your device';
        }
    });
});
