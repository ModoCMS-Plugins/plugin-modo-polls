(function () {
    'use strict';

    var nextIndex = 1000;

    function renumber(container) {
        var rows = container.querySelectorAll('[data-mpl-question]');
        rows.forEach(function (row, index) {
            var num = row.querySelector('.mpl-question-row__num');
            if (num) {
                num.textContent = '#' + (index + 1);
            }
        });
    }

    document.addEventListener('click', function (event) {
        var add = event.target.closest('[data-mpl-add-question]');
        if (add) {
            var template = document.getElementById('mpl-question-template');
            var container = document.querySelector('[data-mpl-questions]');
            if (!template || !container) {
                return;
            }
            var html = template.innerHTML.replace(/__I__/g, String(nextIndex++));
            var wrapper = document.createElement('div');
            wrapper.innerHTML = html.trim();
            var row = wrapper.firstElementChild;
            if (row) {
                container.appendChild(row);
                renumber(container);
            }
            return;
        }

        var remove = event.target.closest('[data-mpl-remove-question]');
        if (remove) {
            var row = remove.closest('[data-mpl-question]');
            var container = document.querySelector('[data-mpl-questions]');
            if (row && container) {
                row.remove();
                renumber(container);
            }
        }
    });

    document.addEventListener('submit', function (event) {
        var form = event.target.closest('form[data-mpl-confirm]');
        if (!form) {
            return;
        }
        var text = form.getAttribute('data-mpl-confirm') || 'Are you sure?';
        if (!window.confirm(text)) {
            event.preventDefault();
        }
    });
})();
