/* Denthub patient search suggestions (shared by Admin, Receptionist, Dentist). */
(function () {
    'use strict';

    var input = document.getElementById('q');
    var menu = document.getElementById('dhPatientSuggest');
    if (!input || !menu) { return; }

    var suggestUrl = input.getAttribute('data-suggest-url') || '../api/patient-suggestions.php';
    var viewUrl = input.getAttribute('data-view-url') || 'view-patient.php';
    var debounceTimer = null;
    var controller = null;
    var items = [];
    var activeIndex = -1;
    var requestId = 0;

    function closeMenu() {
        menu.hidden = true;
        menu.innerHTML = '';
        items = [];
        activeIndex = -1;
        input.setAttribute('aria-expanded', 'false');
    }

    function setActive(index) {
        var links = menu.querySelectorAll('.dh-suggest-item');
        if (!links.length) {
            activeIndex = -1;
            return;
        }
        if (index < 0) { index = links.length - 1; }
        if (index >= links.length) { index = 0; }
        activeIndex = index;
        for (var i = 0; i < links.length; i++) {
            var isActive = i === activeIndex;
            links[i].classList.toggle('is-active', isActive);
            links[i].setAttribute('aria-selected', isActive ? 'true' : 'false');
        }
        if (links[activeIndex] && links[activeIndex].scrollIntoView) {
            links[activeIndex].scrollIntoView({ block: 'nearest' });
        }
    }

    function renderSuggestions(list) {
        menu.innerHTML = '';
        items = list || [];
        activeIndex = -1;
        if (!items.length) {
            var empty = document.createElement('div');
            empty.className = 'dh-suggest-empty';
            empty.textContent = 'No matching patients in your access scope.';
            menu.appendChild(empty);
            menu.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            return;
        }
        items.forEach(function (item) {
            var link = document.createElement('a');
            link.className = 'dh-suggest-item';
            link.setAttribute('role', 'option');
            link.setAttribute('aria-selected', 'false');
            link.href = viewUrl + '?id=' + encodeURIComponent(item.id);

            var name = document.createElement('span');
            name.className = 'dh-suggest-name';
            name.textContent = item.name || '';
            link.appendChild(name);

            var num = document.createElement('span');
            num.className = 'dh-suggest-num';
            num.textContent = item.patient_number || '';
            link.appendChild(num);

            link.addEventListener('mouseenter', function () {
                var links = Array.prototype.slice.call(menu.querySelectorAll('.dh-suggest-item'));
                setActive(links.indexOf(link));
            });

            menu.appendChild(link);
        });
        menu.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    }

    function loadSuggestions(query) {
        if (controller) { controller.abort(); }
        controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        var currentRequest = ++requestId;
        var url = suggestUrl + '?q=' + encodeURIComponent(query);

        fetch(url, {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
            signal: controller ? controller.signal : undefined
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (currentRequest !== requestId) { return; }
                if (input.value.trim() !== query) { return; }
                if (!data || !data.success) {
                    closeMenu();
                    return;
                }
                renderSuggestions(data.suggestions || []);
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') { return; }
                closeMenu();
            });
    }

    input.addEventListener('input', function () {
        var query = input.value.trim();
        if (debounceTimer) { clearTimeout(debounceTimer); }
        if (query === '') {
            if (controller) { controller.abort(); }
            closeMenu();
            return;
        }
        debounceTimer = setTimeout(function () {
            loadSuggestions(query);
        }, 180);
    });

    input.addEventListener('keydown', function (event) {
        if (menu.hidden) {
            if (event.key === 'ArrowDown' && input.value.trim() !== '') {
                event.preventDefault();
                loadSuggestions(input.value.trim());
            }
            return;
        }
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActive(activeIndex + 1);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive(activeIndex - 1);
        } else if (event.key === 'Enter') {
            if (activeIndex >= 0) {
                var active = menu.querySelectorAll('.dh-suggest-item')[activeIndex];
                if (active) {
                    event.preventDefault();
                    window.location.href = active.href;
                }
            }
        } else if (event.key === 'Escape') {
            event.preventDefault();
            closeMenu();
        }
    });

    input.addEventListener('blur', function () {
        setTimeout(function () {
            if (document.activeElement !== input) { closeMenu(); }
        }, 120);
    });

    document.addEventListener('click', function (event) {
        if (!menu.hidden && !menu.contains(event.target) && event.target !== input) {
            closeMenu();
        }
    });

    input.addEventListener('focus', function () {
        if (input.value.trim() !== '' && menu.hidden === false) { return; }
    });
})();
