/*
 * vichan-style behaviour for Schan. Works on the markup the board already outputs and re-applies itself
 * when posts are added (live update / thread update), so nothing here depends on the server rebuilding pages.
 *
 *   - hide posts (remembered in this browser)
 *   - post times as <time>: server time, your local time, or "5 minutes ago"   (Options window)
 *   - [Catalog] [Bottom] [Expand all images] above the posts, [Return] [Catalog] [Top] [Update] [Auto] below
 */
(function () {
	'use strict';
	if (window.schanVichan) { return; }
	window.schanVichan = true;

	var D = document;
	var DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
	var DATE_RE = /(\d{2})\/(\d{2})\/(\d{2})\((\S{2,6})\)(\d{2}):(\d{2}):(\d{2})/;

	function store(key, val) {
		try {
			if (val === undefined) { return localStorage.getItem(key); }
			if (val === null) { localStorage.removeItem(key); } else { localStorage.setItem(key, val); }
		} catch (e) {}
		return null;
	}
	function pad(n) { return (n < 10 ? '0' : '') + n; }
	function el(tag, cls, text) {
		var n = D.createElement(tag);
		if (cls) { n.className = cls; }
		if (text !== undefined) { n.textContent = text; }
		return n;
	}
	function isThread() { return /\/res\/\d+\.html$/.test(location.pathname); }
	function isCatalog() { return /catalog\.html$/.test(location.pathname); }

	/* ---------------------------------------------------------------- post times */

	function timeMode() {
		var m = store('schan_timefmt');
		return (m === 'server' || m === 'relative' || m === 'local') ? m : 'local';
	}

	function relative(ts) {
		var s = Math.max(0, Math.round((Date.now() - ts) / 1000)), n;
		if (s < 10) { return 'Just now'; }
		if (s < 60) { return s + ' seconds ago'; }
		n = Math.floor(s / 60);
		if (n < 60) { return n + ' minute' + (n === 1 ? '' : 's') + ' ago'; }
		n = Math.floor(n / 60);
		if (n < 24) { return n + ' hour' + (n === 1 ? '' : 's') + ' ago'; }
		n = Math.floor(n / 24);
		if (n < 30) { return n + ' day' + (n === 1 ? '' : 's') + ' ago'; }
		if (n < 365) { n = Math.floor(n / 30); return n + ' month' + (n === 1 ? '' : 's') + ' ago'; }
		n = Math.floor(n / 365);
		return n + ' year' + (n === 1 ? '' : 's') + ' ago';
	}

	function renderTime(t) {
		var ts = parseInt(t.getAttribute('data-ts'), 10);
		if (!ts) { return; }
		var mode = timeMode(), d = new Date(ts), orig = t.getAttribute('data-orig') || '';
		if (mode === 'server') {
			t.textContent = orig;
			t.removeAttribute('title');
		} else if (mode === 'relative') {
			t.textContent = relative(ts);
			t.title = d.toLocaleString();
		} else {
			t.textContent = pad(d.getMonth() + 1) + '/' + pad(d.getDate()) + '/' + String(d.getFullYear()).slice(-2)
				+ ' (' + DAYS[d.getDay()] + ') ' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
			t.title = orig + ' (server time)';
		}
	}

	function renderTimes() {
		var all = D.querySelectorAll('time[data-ts]');
		for (var i = 0; i < all.length; i++) { renderTime(all[i]); }
	}

	function enhanceTime(intro) {
		var label = intro.querySelector('label');
		if (!label || label.querySelector('time')) { return; }
		var tz = (typeof schanServerTZ === 'number') ? schanServerTZ : 0;
		for (var n = label.firstChild; n; n = n.nextSibling) {
			if (n.nodeType !== 3) { continue; }
			var m = DATE_RE.exec(n.nodeValue);
			if (!m) { continue; }
			var ts = Date.UTC(2000 + parseInt(m[1], 10), parseInt(m[2], 10) - 1, parseInt(m[3], 10),
				parseInt(m[5], 10), parseInt(m[6], 10), parseInt(m[7], 10)) - tz * 1000;
			if (isNaN(ts)) { return; }
			var after = n.splitText(m.index + m[0].length);
			n.nodeValue = n.nodeValue.slice(0, m.index);
			var t = D.createElement('time');
			t.setAttribute('datetime', new Date(ts).toISOString());
			t.setAttribute('data-ts', String(ts));
			t.setAttribute('data-orig', m[0]);
			t.textContent = m[0];
			label.insertBefore(t, after);
			renderTime(t);
			return;
		}
	}

	/* ---------------------------------------------------------------- hidden posts */

	function boardOf(post) {
		var tag = post.querySelector('.boardtag a');
		if (tag) {
			var m = (tag.getAttribute('href') || '').match(/\/([a-z0-9_-]+)\/?$/i);
			if (m) { return m[1].toLowerCase(); }
		}
		return (typeof currentBoard !== 'undefined' && currentBoard) ? currentBoard : '';
	}
	function postId(post) { return (post.id || '').replace(/^post/, ''); }
	function hideKey(post) { return boardOf(post) + ':' + postId(post); }

	function hiddenSet() {
		try { return JSON.parse(store('schan_hideposts') || '{}') || {}; } catch (e) { return {}; }
	}
	function saveHidden(o) { store('schan_hideposts', JSON.stringify(o)); }

	function setHidden(post, hide) {
		var o = hiddenSet(), k = hideKey(post);
		if (hide) { o[k] = 1; } else { delete o[k]; }
		saveHidden(o);
		post.classList.toggle('schan-post-hidden', hide);
	}

	/* ---------------------------------------------------------------- post menu */

	var menu = null, menuPost = null;

	function closeMenu() {
		if (menu && menu.parentNode) { menu.parentNode.removeChild(menu); }
		menu = menuPost = null;
	}

	function colors() {
		var probe = D.querySelector('div.reply:not(.schan-pv), td.reply'), bg = probe ? getComputedStyle(probe).backgroundColor : '';
		if (!bg || bg === 'transparent' || /,\s*0\)$/.test(bg)) { bg = getComputedStyle(D.body).backgroundColor; }
		if (!bg || bg === 'transparent' || /,\s*0\)$/.test(bg)) { bg = '#fff'; }
		return { bg: bg, fg: getComputedStyle(D.body).color };
	}

	function menuItem(text, fn) {
		var li = el('li'), a = el('a', '', text);
		a.href = '#';
		a.addEventListener('click', function (e) {
			e.preventDefault();
			var p = menuPost;
			closeMenu();
			fn(p);
		});
		li.appendChild(a);
		return li;
	}

	function copyText(text) {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).catch(function () {});
			return;
		}
		var ta = el('textarea');
		ta.value = text;
		ta.style.cssText = 'position:fixed;left:-999px;top:0;';
		D.body.appendChild(ta);
		ta.select();
		try { D.execCommand('copy'); } catch (e) {}
		D.body.removeChild(ta);
	}

	function openMenu(btn, post) {
		var same = menuPost === post;
		closeMenu();
		if (same) { return; }
		menuPost = post;
		menu = el('ul', 'schan-post-menu');
		var c = colors();
		menu.style.background = c.bg;
		menu.style.color = c.fg;

		var isOp = post.classList.contains('op');
		if (isOp) {
			var tt = post.querySelector('.threadtoggle a');
			if (tt) { menu.appendChild(menuItem('Hide thread', function () { tt.click(); })); }
		} else {
			var hidden = post.classList.contains('schan-post-hidden');
			menu.appendChild(menuItem(hidden ? 'Show post' : 'Hide post', function (p) { setHidden(p, !hidden); }));
		}

		var report = post.querySelector('.reflink a[href*="report="]');
		if (report) {
			menu.appendChild(menuItem('Report', function () { window.open(report.getAttribute('href'), '_blank'); }));
		}

		var id = postId(post), cb = post.querySelector('input[type="checkbox"][name="delete[]"]');
		if (cb) {
			menu.appendChild(menuItem('Delete post', function () {
				cb.checked = true;
				var pw = D.getElementById('deletepostpassword');
				if (pw) {
					pw.scrollIntoView({ block: 'center' });
					pw.focus();
				}
			}));
		}

		menu.appendChild(menuItem('Copy link', function () {
			copyText(location.origin + location.pathname + location.search + '#' + id);
		}));
		var quote = post.querySelector('.reflink a[href*="#q"]');
		if (quote && D.getElementById('message')) {
			menu.appendChild(menuItem('Quote post', function () { quote.click(); }));
		}

		D.body.appendChild(menu);
		var r = btn.getBoundingClientRect(), vw = D.documentElement.clientWidth, vh = window.innerHeight;
		var left = Math.min(r.left, Math.max(0, vw - menu.offsetWidth - 4));
		var top = r.bottom + 2;
		if (top + menu.offsetHeight > vh - 4) { top = Math.max(4, r.top - menu.offsetHeight - 2); }
		menu.style.left = left + 'px';
		menu.style.top = top + 'px';
	}

	function enhanceMenu(post) {
		// the per-post triangle menu is gone, the only button is the thread collapse one on OPs (see header.html)
		return;
	}

	/* ---------------------------------------------------------------- expand all images */

	var expandedAll = false;

	function imageThumbs() {
		var out = [], nodes = D.querySelectorAll('[id^="thumbfile"]');
		for (var i = 0; i < nodes.length; i++) {
			var id = nodes[i].id.slice(9), src = D.getElementById('expand' + id);
			if (!src || !D.getElementById('file' + id)) { continue; }
			var html = src.textContent || '';
			try { html = decodeURIComponent(html); } catch (e) {}
			if (/<img[ >]/i.test(html) && !/<(video|object)[ >]/i.test(html)) { out.push(id); }
		}
		return out;
	}

	function setExpandAll(on, link) {
		var ids = imageThumbs();
		for (var i = 0; i < ids.length; i++) {
			var full = D.getElementById('file' + ids[i]);
			var open = full && full.style.display !== 'none' && full.style.display !== '';
			if (on !== open && window.expandFile) { window.expandFile(null, ids[i]); }
		}
		expandedAll = on;
		var links = D.querySelectorAll('.schan-expandall');
		for (var j = 0; j < links.length; j++) { links[j].textContent = on ? 'Collapse all images' : 'Expand all images'; }
		if (link) { link.textContent = on ? 'Collapse all images' : 'Expand all images'; }
	}

	/* ---------------------------------------------------------------- nav links */

	function baseURL() {
		return location.pathname.replace(/res\/\d+\.html$/, '').replace(/(catalog|index|\d+)\.html$/, '');
	}

	function navLink(text, href, fn) {
		var a = el('a', '', text);
		a.href = href || '#';
		if (fn) {
			a.addEventListener('click', function (e) { e.preventDefault(); fn(a); });
		}
		return a;
	}

	function bracket(parent, node) {
		parent.appendChild(D.createTextNode('['));
		parent.appendChild(node);
		parent.appendChild(D.createTextNode('] '));
	}

	function buildNav(bottom) {
		var box = el('div', 'schan-nav ' + (bottom ? 'schan-nav-bottom' : 'schan-nav-top'));
		var base = baseURL(), thread = isThread();
		// which index buttons are on is set in the mod panel (Site > Index buttons), see inc/site/nav.php
		var navCfg = (window.schanNav && window.schanNav.index) || {};
		var navOn = function (k) { return navCfg[k] === undefined || !!navCfg[k]; };

		if (bottom && thread) { bracket(box, navLink('Return', base)); }
		if (!isCatalog() && (thread || navOn('catalog'))) { bracket(box, navLink('Catalog', base + 'catalog.html')); }
		var topBtn = function () { bracket(box, navLink('Top', '#', function () { window.scrollTo(0, 0); })); };
		var bottomBtn = function () { bracket(box, navLink('Bottom', '#', function () { window.scrollTo(0, D.documentElement.scrollHeight); })); };
		var expandBtn = function () {
			var x = navLink('Expand all images', '#', function (a) { setExpandAll(!expandedAll, a); });
			x.className = 'schan-expandall';
			x.textContent = expandedAll ? 'Collapse all images' : 'Expand all images';
			bracket(box, x);
		};
		if (!thread && !isCatalog()) {
			// thread index: same buttons in one row at the top and the bottom, only Top / Bottom differ
			if (navOn('jump')) { if (bottom) { topBtn(); } else { bottomBtn(); } }
			if (navOn('expand')) { expandBtn(); }
		} else if (bottom) {
			topBtn();
		} else {
			bottomBtn();
			if (!isCatalog()) { expandBtn(); }
		}

		if (bottom && thread && window.schanLiveUpdate) {
			bracket(box, navLink('Update', '#', function () { window.schanLiveUpdate.now(); }));
			var lab = el('label', 'schan-auto'), cb = D.createElement('input');
			cb.type = 'checkbox';
			cb.checked = window.schanLiveUpdate.isAuto();
			cb.addEventListener('change', function () {
				window.schanLiveUpdate.auto(cb.checked);
				store('schan_autoupdate', cb.checked ? '1' : '0');
			});
			lab.appendChild(cb);
			lab.appendChild(D.createTextNode(' Auto update'));
			box.appendChild(lab);
			if (store('schan_autoupdate') === '0') {
				cb.checked = false;
				window.schanLiveUpdate.auto(false);
			}
		}
		return box;
	}

	function addNav() {
		var form = D.getElementById('delform');
		if (!form || D.querySelector('.schan-nav')) { return; }
		var topNav = buildNav(false), bottomNav = buildNav(true);
		// a row with every button switched off is left out
		if (topNav.childNodes.length) { form.parentNode.insertBefore(topNav, form); }
		if (bottomNav.childNodes.length) { form.parentNode.insertBefore(bottomNav, form.nextSibling); }
	}

	/* ---------------------------------------------------------------- wiring */

	function enhancePost(post) {
		var intro = post.querySelector('p.intro');
		if (!intro) { return; }
		enhanceMenu(post);
		enhanceTime(intro);
		if (!post.hasAttribute('data-vc')) {
			post.setAttribute('data-vc', '1');
			if (hiddenSet()[hideKey(post)] && !post.classList.contains('op')) {
				post.classList.add('schan-post-hidden');
			}
		}
	}

	function enhanceAll(root) {
		var posts = (root || D).querySelectorAll('#posts .post[id^="post"], #posts div.op, #posts div.reply[id^="post"]');
		for (var i = 0; i < posts.length; i++) { enhancePost(posts[i]); }
	}

	function init() {
		enhanceAll();
		addNav();

		var box = D.getElementById('posts');
		if (box && window.MutationObserver) {
			var timer = null;
			new MutationObserver(function () {
				clearTimeout(timer);
				timer = setTimeout(function () { enhanceAll(); }, 30);
			}).observe(box, { childList: true, subtree: true });
		}
		D.addEventListener('schan:updated', function () { enhanceAll(); });

		D.addEventListener('click', function (e) {
			if (menu && !(e.target.closest && e.target.closest('.schan-post-menu'))) { closeMenu(); }
		});
		D.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeMenu(); } });
		window.addEventListener('scroll', closeMenu, { passive: true });
		window.addEventListener('resize', closeMenu);

		setInterval(function () { if (timeMode() === 'relative') { renderTimes(); } }, 30000);
	}

	window.schanVichanApi = { renderTimes: renderTimes, enhance: enhanceAll };

	if (D.readyState === 'loading') { D.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
