(function () {
    'use strict';

    document.addEventListener('submit', function (event) {
        var form = event.target.closest('form[data-mpl-form]');
        if (!form) {
            return;
        }
        var button = form.querySelector('.mpl-submit');
        if (button) {
            button.disabled = true;
        }
    });
})();
