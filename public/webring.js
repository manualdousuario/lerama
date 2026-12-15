/*
 * Webring do Lerama.
 *
 * <div id="lerama-webring"></div>
 * <script src="https://lerama.example/webring.js" async></script>
 *
 * O site entra quando este script roda nele pela primeira vez. A barra
 * usa estilos de especificidade zero (:where) e pode ser trocada pelo CSS do site.
 */
(function () {
    'use strict';

    var script = document.currentScript;
    if (!script || !window.fetch) return;

    var base = script.src.replace(/\/webring\.js(?:[?#].*)?$/, '');

    var labels = {
        pt: { prev: 'Site anterior', next: 'Próximo site', random: 'Site aleatório', hub: 'Webring do Lerama' },
        en: { prev: 'Previous site', next: 'Next site', random: 'Random site', hub: 'Lerama webring' },
        es: { prev: 'Sitio anterior', next: 'Sitio siguiente', random: 'Sitio aleatorio', hub: 'Webring de Lerama' }
    };
    var lang = (document.documentElement.lang || navigator.language || 'pt').slice(0, 2).toLowerCase();
    var t = labels[lang] || labels.en;

    var css = ':where(.lerama-webring){display:flex;align-items:center;justify-content:center;gap:.75em;'
        + 'margin:1em auto;font:inherit;font-size:.9em}'
        + ':where(.lerama-webring a){color:inherit}'
        + ':where(.lerama-webring .lerama-webring-hub){font-weight:bold}';

    function link(href, text, title, className) {
        var a = document.createElement('a');
        a.href = href;
        a.textContent = text;
        a.title = title;
        a.className = className;
        return a;
    }

    function render(data) {
        var target = document.getElementById('lerama-webring');
        var nav = document.createElement('nav');
        nav.className = 'lerama-webring';
        nav.setAttribute('aria-label', t.hub);

        var style = document.createElement('style');
        style.textContent = css;
        nav.appendChild(style);

        nav.appendChild(link(data.prev, '←', t.prev, 'lerama-webring-prev'));
        nav.appendChild(link(data.hub, 'Lerama', t.hub, 'lerama-webring-hub'));
        nav.appendChild(link(data.random, '?', t.random, 'lerama-webring-random'));
        nav.appendChild(link(data.next, '→', t.next, 'lerama-webring-next'));

        if (target) {
            target.appendChild(nav);
        } else if (script.parentNode) {
            script.parentNode.insertBefore(nav, script.nextSibling);
        }
    }

    var page = location.origin + location.pathname;

    fetch(base + '/webring/check?page=' + encodeURIComponent(page), { credentials: 'omit' })
        .then(function (response) {
            return response.json().then(function (data) {
                if (!response.ok) {
                    console.info('[Lerama webring] ' + location.host + ' não faz parte do webring: ' + (data.hub || base + '/webring'));
                    return;
                }
                render(data);
            });
        })
        .catch(function () {});
})();
