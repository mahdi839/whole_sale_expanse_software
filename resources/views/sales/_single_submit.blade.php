{{-- Stops a form marked data-single-submit from being sent twice (double click, double Enter). --}}
<script>
(function () {
    document.querySelectorAll('form[data-single-submit]').forEach(function (form) {
        var buttons = form.querySelectorAll('button[type="submit"], input[type="submit"]');

        buttons.forEach(function (button) {
            button.dataset.originalHtml = button.innerHTML;
        });

        form.addEventListener('submit', function (event) {
            if (form.dataset.submitting === '1') {
                event.preventDefault();
                return;
            }

            // Another script cancelled this submit, so nothing is being sent.
            if (event.defaultPrevented) {
                return;
            }

            form.dataset.submitting = '1';
            buttons.forEach(function (button) {
                button.disabled = true;
                if (button.dataset.loadingText) {
                    button.textContent = button.dataset.loadingText;
                }
            });
        });
    });

    // Coming back with the browser Back button can restore the page as it was
    // left (buttons still disabled), so make it usable again.
    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) {
            return;
        }

        document.querySelectorAll('form[data-single-submit]').forEach(function (form) {
            form.dataset.submitting = '';
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                button.disabled = false;
                if (button.dataset.originalHtml) {
                    button.innerHTML = button.dataset.originalHtml;
                }
            });
        });
    });
})();
</script>
