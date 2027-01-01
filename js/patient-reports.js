document.querySelectorAll('form.delete').forEach(form => {
    form.addEventListener('submit', event => {
        const title = form.closest('article').querySelector('strong').textContent;
        if (!window.confirm('Permanently delete “' + title + '”?')) event.preventDefault();
    });
});
