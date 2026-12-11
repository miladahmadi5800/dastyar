/**
 * Dastyar settings screen: tabs, FAQ repeater, media picker, index rebuild, test box.
 */
(function () {
	'use strict';

	var A = window.dastyarAdmin || {};
	var T = A.i18n || {};

	function fmt(s) {
		var args = Array.prototype.slice.call(arguments, 1);
		return String(s).replace(/%(\d)\$s|%s/g, function (m, n) {
			return n ? args[n - 1] : args.shift();
		});
	}

	function api(path, method, body) {
		return fetch(A.api + path, {
			method: method || 'GET',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': A.nonce },
			body: body ? JSON.stringify(body) : undefined,
			credentials: 'same-origin'
		}).then(function (r) {
			return r.json().then(function (d) {
				if (!r.ok) {
					throw new Error(d && d.message ? d.message : T.error);
				}
				return d;
			});
		});
	}

	/* Tabs (hash keeps the tab after saving). */
	var tabs = document.querySelectorAll('.dastyar-tabs .nav-tab');
	var form = document.querySelector('.dastyar-form');
	function show(slug) {
		var found = false;
		tabs.forEach(function (t) {
			var on = t.getAttribute('href') === '#' + slug;
			found = found || on;
			t.classList.toggle('nav-tab-active', on);
			t.setAttribute('aria-selected', on ? 'true' : 'false');
		});
		if (!found) {
			return show('general');
		}
		document.querySelectorAll('.dastyar-panel').forEach(function (p) {
			p.hidden = p.id !== 'dastyar-panel-' + slug;
		});
		if (form) {
			var ref = form.querySelector('input[name="_wp_http_referer"]');
			if (ref) {
				ref.value = ref.value.replace(/#.*$/, '') + '#' + slug;
			}
		}
	}
	tabs.forEach(function (t) {
		t.addEventListener('click', function (e) {
			e.preventDefault();
			var slug = t.getAttribute('href').slice(1);
			history.replaceState(null, '', '#' + slug);
			show(slug);
		});
	});
	show((location.hash || '#general').slice(1));

	/* FAQ repeater. */
	var list = document.getElementById('dastyar-faq');
	var tpl = document.getElementById('dastyar-faq-tpl');
	var add = document.getElementById('dastyar-faq-add');
	if (list && tpl && add) {
		add.addEventListener('click', function () {
			var html = tpl.innerHTML.replace(/__i__/g, 'n' + Date.now());
			list.insertAdjacentHTML('beforeend', html);
			var first = list.lastElementChild.querySelector('input');
			if (first) {
				first.focus();
			}
		});
		list.addEventListener('click', function (e) {
			if (e.target.closest('[data-dastyar-remove]')) {
				e.target.closest('.dastyar-faq__row').remove();
			}
		});
	}

	/* Media picker. */
	document.querySelectorAll('[data-dastyar-media]').forEach(function (b) {
		b.addEventListener('click', function () {
			if (!window.wp || !wp.media) {
				return;
			}
			var target = document.querySelector(b.getAttribute('data-dastyar-media'));
			var frame = wp.media({ title: T.choose, multiple: false, library: { type: 'image' } });
			frame.on('select', function () {
				var a = frame.state().get('selection').first().toJSON();
				target.value = (a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url);
			});
			frame.open();
		});
	});

	/* Rebuild the index in batches with a progress bar. */
	var rebuild = document.getElementById('dastyar-rebuild');
	var bar = document.getElementById('dastyar-progress');
	var status = document.getElementById('dastyar-index-status');
	if (rebuild) {
		rebuild.addEventListener('click', function () {
			rebuild.disabled = true;
			bar.hidden = false;
			bar.value = 0;
			(function step(offset) {
				api('admin/index', 'POST', { offset: offset }).then(function (r) {
					bar.value = r.total ? Math.round(r.next / r.total * 100) : 100;
					status.textContent = fmt(T.building, r.next, r.total);
					if (r.done) {
						status.textContent = fmt(T.done, r.total);
						rebuild.disabled = false;
						return;
					}
					step(r.next);
				}).catch(function (e) {
					status.textContent = e.message;
					rebuild.disabled = false;
				});
			}(0));
		});
	}

	/* Test box. */
	var q = document.getElementById('dastyar-test-q');
	var go = document.getElementById('dastyar-test');
	var out = document.getElementById('dastyar-test-result');
	function test() {
		if (!q.value.trim()) {
			return;
		}
		go.disabled = true;
		out.textContent = '…';
		api('admin/test', 'POST', { message: q.value }).then(function (r) {
			out.textContent = '';
			var ans = document.createElement('div');
			ans.className = 'dastyar-answer';
			ans.textContent = r.answer.text || '—';
			out.appendChild(ans);
			if (r.faq) {
				var f = document.createElement('p');
				f.textContent = T.faqHit + ' ' + r.faq.q + ' (' + T.score + ' ' + r.faq.score + ')';
				out.appendChild(f);
			}
			var ul = document.createElement('ol');
			(r.matches || []).forEach(function (m) {
				var li = document.createElement('li');
				var a = document.createElement('a');
				a.href = m.url;
				a.target = '_blank';
				a.rel = 'noopener';
				a.textContent = m.title;
				li.appendChild(a);
				li.appendChild(document.createTextNode(' — ' + T.score + ' ' + m.score));
				ul.appendChild(li);
			});
			if (!ul.children.length) {
				var none = document.createElement('p');
				none.textContent = T.noMatch;
				out.appendChild(none);
			} else {
				out.appendChild(ul);
			}
		}).catch(function (e) {
			out.textContent = e.message;
		}).then(function () {
			go.disabled = false;
		});
	}
	if (go) {
		go.addEventListener('click', test);
		q.addEventListener('keydown', function (e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				test();
			}
		});
	}
}());
