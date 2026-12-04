/*
 * Linkwise Bookmarks: the archive, tag filters and pages update the list in place,
 * without reloading the page. Without JavaScript the links still work as normal links.
 * When the list changes, a "linkwise:updated" event is fired on document with the new
 * page in event.detail.doc, so themes can refresh their own parts (an index, for example).
 */
(function () {
	'use strict';

	var root = document.getElementById('linkwise');
	if (!root || !window.fetch || !window.history || !window.DOMParser) { return; }

	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var live = document.createElement('p');
	live.className = 'linkwise-aviso';
	live.setAttribute('aria-live', 'polite');
	live.setAttribute('role', 'status');
	live.style.cssText = 'position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap';
	root.parentNode.insertBefore(live, root);

	var controller = null;
	var lastSearch = window.location.search;
	root.style.transition = reduce ? '' : 'opacity .15s ease';

	function isListLink(a) {
		if (!a || !a.href || a.target || a.hasAttribute('download')) { return false; }
		if (!a.closest('.linkwise-archivo, .linkwise-filtro, .linkwise-paginas, .linkwise__etiquetas')) { return false; }
		var u = new URL(a.href, window.location.href);
		return u.origin === window.location.origin && u.pathname === window.location.pathname;
	}

	function clean(url) {
		var u = new URL(url, window.location.href);
		u.hash = '';
		return u.toString();
	}

	function summary(el) {
		var f = el.querySelector('.linkwise-filtro');
		if (f) { return f.textContent.replace(/\s+/g, ' ').trim(); }
		var p = el.querySelector('.linkwise-paginas__actual');
		return p ? p.textContent.trim() : '';
	}

	function load(url, push, fromBottom) {
		if (controller) { controller.abort(); }
		controller = 'AbortController' in window ? new AbortController() : null;

		var top = root.getBoundingClientRect().top;
		root.style.minHeight = root.offsetHeight + 'px';
		root.setAttribute('aria-busy', 'true');
		root.classList.add('linkwise--cargando');
		root.style.opacity = '.45';

		return fetch(url, { credentials: 'same-origin', signal: controller ? controller.signal : undefined })
			.then(function (r) {
				if (!r.ok) { throw new Error(r.status); }
				return r.text();
			})
			.then(function (html) {
				var doc = new DOMParser().parseFromString(html, 'text/html');
				var fresh = doc.getElementById('linkwise');
				if (!fresh) { throw new Error('no list'); }

				root.innerHTML = fresh.innerHTML;
				root.style.minHeight = '';
				root.removeAttribute('aria-busy');
				root.classList.remove('linkwise--cargando');
				root.style.opacity = '';

				if (push) { window.history.pushState({ linkwise: true }, '', url); }
				lastSearch = new URL(url).search;
				document.title = doc.title || document.title;
				live.textContent = summary(root);

				// Only scroll when the start of the list is out of sight (pages, at the bottom).
				if (fromBottom || top < 0) {
					var y = root.getBoundingClientRect().top + window.pageYOffset - 24;
					window.scrollTo({ top: y, behavior: reduce ? 'auto' : 'smooth' });
				}

				document.dispatchEvent(new CustomEvent('linkwise:updated', { detail: { doc: doc, url: url } }));
			})
			.catch(function (err) {
				if (err && err.name === 'AbortError') { return; }
				window.location.href = url; // Fall back to a normal page load.
			});
	}

	document.addEventListener('click', function (e) {
		if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
		var a = e.target.closest ? e.target.closest('a') : null;
		if (!isListLink(a)) { return; }
		e.preventDefault();
		load(clean(a.href), true, !!a.closest('.linkwise-paginas'));
	});

	// Back and forward: reload the list only when its filters changed (not for #anchors).
	window.addEventListener('popstate', function () {
		if (window.location.search === lastSearch) { return; }
		lastSearch = window.location.search;
		load(clean(window.location.href), false, false);
	});

	// The no-JavaScript links end in #linkwise; drop it from the address bar.
	if (window.location.hash === '#linkwise' && window.history.replaceState) {
		window.history.replaceState(window.history.state, '', clean(window.location.href));
	}
})();
