(function () {
    'use strict';

    /* Rybbit custom event; does nothing when tracking is off or blocked */
    function track(name, props) {
        try { window.rybbit.event(name, props); } catch (e) {}
    }

    /* Light/dark theme */
    function initTheme() {
        var toggle = document.getElementById('darkModeToggle');
        if (!toggle) return;

        var lightIcon = document.getElementById('lightIcon');
        var darkIcon = document.getElementById('darkIcon');

        function apply(dark) {
            document.documentElement.classList.toggle('dark', dark);
            if (lightIcon) lightIcon.classList.toggle('hidden', !dark);
            if (darkIcon) darkIcon.classList.toggle('hidden', dark);
            toggle.setAttribute('aria-pressed', dark ? 'true' : 'false');
        }

        apply(document.documentElement.classList.contains('dark'));

        toggle.addEventListener('click', function () {
            var dark = !document.documentElement.classList.contains('dark');
            apply(dark);
            try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch (e) {}
        });
    }

    /* Mobile nav menu */
    function initMobileMenu() {
        var toggle = document.getElementById('mobileMenuToggle');
        var menu = document.getElementById('mobileMenu');
        if (!toggle || !menu) return;

        var openIcon = document.getElementById('menuOpenIcon');
        var closeIcon = document.getElementById('menuCloseIcon');

        toggle.addEventListener('click', function () {
            var isOpen = menu.classList.toggle('flex');
            menu.classList.toggle('hidden', !isOpen);
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            if (openIcon) openIcon.classList.toggle('hidden', isOpen);
            if (closeIcon) closeIcon.classList.toggle('hidden', !isOpen);
        });
    }

    /* Copy badge */
    function initBadgeCopy() {
        var btn = document.getElementById('copySeloLerama');
        if (!btn) return;

        btn.addEventListener('click', function () {
            var cfg = window.LERAMA || {};
            var appUrl = cfg.appUrl || '';
            var html = '<a href="' + appUrl + '"><img src="' + appUrl + '/88x31.gif" srcset="' + appUrl + '/88x31@2x.png 2x" alt="Lerama" width="88" height="31"></a>';
            var original = btn.innerHTML;

            navigator.clipboard.writeText(html)
                .then(function () {
                    btn.innerHTML = '<i class="ti ti-check"></i> ' + ((cfg.i18n && cfg.i18n.footerCopied) || '');
                    setTimeout(function () { btn.innerHTML = original; }, 2000);
                })
                .catch(function (err) {
                    console.error('Copy failed: ', err);
                    alert((cfg.i18n && cfg.i18n.footerCopyError) || 'Copy failed.');
                });
        });
    }

    /* Home: saved view mode and filters */
    function initHomeView() {
        var simplifiedCheckbox = document.getElementById('simplified-view');
        var viewModeSelect = document.getElementById('view-mode');
        var listView = document.getElementById('list-view');
        var cardsView = document.getElementById('cards-view');

        if (simplifiedCheckbox && viewModeSelect && listView && cardsView) {
            var updateView = function () {
                var isSimplified = simplifiedCheckbox.checked;
                var isCards = viewModeSelect.value === 'cards';

                listView.classList.toggle('hidden', isCards);
                cardsView.classList.toggle('hidden', !isCards);

                [listView, cardsView].forEach(function (view) {
                    view.querySelectorAll('.image-thumbnail').forEach(function (el) {
                        el.classList.toggle('hidden', isSimplified);
                    });
                });
                listView.querySelectorAll('.content').forEach(function (el) {
                    el.classList.toggle('hidden', isSimplified);
                });
            };

            try {
                if (localStorage.getItem('simplifiedView') === 'true') simplifiedCheckbox.checked = true;
                viewModeSelect.value = localStorage.getItem('viewMode') || 'cards';
                localStorage.setItem('viewMode', viewModeSelect.value);
            } catch (e) {}

            updateView();

            simplifiedCheckbox.addEventListener('change', function () {
                try { localStorage.setItem('simplifiedView', this.checked); } catch (e) {}
                updateView();
                track('simplified_toggle', { state: this.checked ? 'on' : 'off' });
            });
            viewModeSelect.addEventListener('change', function () {
                try { localStorage.setItem('viewMode', this.value); } catch (e) {}
                updateView();
                track('view_mode_change', { mode: this.value });
            });
        }

        var categorySelect = document.getElementById('category-select');
        var tagSelect = document.getElementById('tag-select');
        var latestPerFeed = document.getElementById('latest-per-feed');
        var saveFilterBtn = document.getElementById('save-filter-btn');
        var clearFilterBtn = document.getElementById('clear-filter-btn');

        if (!categorySelect || !tagSelect || !saveFilterBtn || !clearFilterBtn) return;

        var filterForm = categorySelect.closest('form');
        if (!filterForm) return;

        categorySelect.addEventListener('change', function () { filterForm.submit(); });
        tagSelect.addEventListener('change', function () { filterForm.submit(); });
        if (latestPerFeed) {
            latestPerFeed.addEventListener('change', function () {
                track('latest_per_feed_toggle', { state: this.checked ? 'on' : 'off' });
                filterForm.submit();
            });
        }

        try {
            var savedCategory = localStorage.getItem('savedFilterCategory');
            var savedTag = localStorage.getItem('savedFilterTag');
            if (!categorySelect.value && !tagSelect.value && (savedCategory || savedTag)) {
                if (savedCategory) categorySelect.value = savedCategory;
                if (savedTag) tagSelect.value = savedTag;
                filterForm.submit();
            }
        } catch (e) {}

        saveFilterBtn.addEventListener('click', function () {
            try {
                localStorage.setItem('savedFilterCategory', categorySelect.value);
                localStorage.setItem('savedFilterTag', tagSelect.value);
            } catch (e) {}

            var icon = saveFilterBtn.querySelector('i');
            var origClass = icon ? icon.className : '';
            if (icon) icon.className = 'ti ti-bookmark-filled';
            saveFilterBtn.classList.add('btn-success');
            setTimeout(function () {
                if (icon) icon.className = origClass;
                saveFilterBtn.classList.remove('btn-success');
            }, 2000);
        });

        clearFilterBtn.addEventListener('click', function () {
            try {
                localStorage.removeItem('savedFilterCategory');
                localStorage.removeItem('savedFilterTag');
            } catch (e) {}
            categorySelect.value = '';
            tagSelect.value = '';
            window.location.href = '/';
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initTheme();
        initMobileMenu();
        initBadgeCopy();
        initHomeView();
    });
})();
