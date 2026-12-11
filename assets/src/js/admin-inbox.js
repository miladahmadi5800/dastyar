/**
 * Dastyar inbox: list of conversations, thread view, replies. Polls while the screen is visible.
 */
(function () {
	'use strict';

	var A = window.dastyarAdmin || {};
	var T = A.i18n || {};
	var listEl = document.getElementById('dastyar-chats');
	var thread = document.getElementById('dastyar-thread');
	if (!listEl || !thread) {
		return;
	}
	var current = A.open || 0;
	var lastId = 0;
	var timer = null;
	var who = { user: T.visitor, bot: T.bot, agent: T.you, system: '' };

	function api(path, method, body) {
		return fetch(A.api + path, {
			method: method || 'GET',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': A.nonce },
			body: body ? JSON.stringify(body) : undefined,
			credentials: 'same-origin',
			cache: 'no-store'
		}).then(function (r) {
			return r.json().then(function (d) {
				if (!r.ok) {
					throw new Error(d && d.message ? d.message : T.error);
				}
				return d;
			});
		});
	}

	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) {
			n.className = cls;
		}
		if (text !== undefined && text !== null) {
			n.textContent = text;
		}
		return n;
	}

	function time(iso) {
		try {
			return new Date(iso).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'short', timeStyle: 'short' });
		} catch (e) {
			return iso;
		}
	}

	function renderList(rows) {
		listEl.textContent = '';
		if (!rows.length) {
			listEl.appendChild(el('li', 'dastyar-empty', T.empty));
			return;
		}
		rows.forEach(function (r) {
			var li = el('li');
			var b = el('button', 'dastyar-chat' + (r.id === current ? ' is-active' : '') + (r.unread ? ' is-unread' : '') + (r.status === 'closed' ? ' is-closed' : ''));
			b.type = 'button';
			var top = el('span', 'dastyar-chat__top');
			top.appendChild(el('strong', null, r.name));
			if (r.unread) {
				top.appendChild(el('span', 'dastyar-chat__count', Number(r.unread).toLocaleString(document.documentElement.lang || undefined)));
			}
			b.appendChild(top);
			b.appendChild(el('span', 'dastyar-chat__last', r.last));
			b.appendChild(el('time', 'dastyar-chat__time', time(r.updated)));
			b.addEventListener('click', function () {
				openChat(r.id);
			});
			li.appendChild(b);
			listEl.appendChild(li);
		});
	}

	function refreshList() {
		return api('admin/chats').then(renderList).catch(function () {});
	}

	function addMessages(box, messages) {
		messages.forEach(function (m) {
			lastId = Math.max(lastId, m.id);
			var d = el('div', 'dastyar-m dastyar-m--' + m.from);
			if (who[m.from]) {
				d.appendChild(el('span', 'dastyar-m__who', who[m.from]));
			}
			d.appendChild(el('div', 'dastyar-m__text', m.text));
			d.appendChild(el('time', 'dastyar-m__time', time(m.time)));
			box.appendChild(d);
		});
		box.scrollTop = box.scrollHeight;
	}

	function openChat(id) {
		current = id;
		lastId = 0;
		thread.textContent = '…';
		api('admin/chats/' + id).then(function (c) {
			thread.textContent = '';
			var head = el('header', 'dastyar-thread__head');
			var info = el('div');
			info.appendChild(el('h2', null, c.name));
			var phone = el('a', 'dastyar-thread__phone', c.phone);
			phone.href = 'tel:' + c.phone.replace(/[^0-9+]/g, '');
			phone.dir = 'ltr';
			info.appendChild(phone);
			var wa = el('a', 'button button-small', T.whatsapp);
			wa.href = 'https://wa.me/' + c.phone.replace(/\D/g, '').replace(/^0/, '98');
			wa.target = '_blank';
			wa.rel = 'noopener';
			info.appendChild(document.createTextNode(' '));
			info.appendChild(wa);
			if (c.page) {
				var p = el('p', 'description', T.page + ': ');
				var a = el('a', null, c.page);
				a.href = c.page;
				a.target = '_blank';
				a.rel = 'noopener';
				a.dir = 'ltr';
				p.appendChild(a);
				info.appendChild(p);
			}
			head.appendChild(info);
			var actions = el('div', 'dastyar-thread__actions');
			if (c.status === 'open') {
				var close = el('button', 'button', T.close);
				close.type = 'button';
				close.addEventListener('click', function () {
					api('admin/chats/' + id + '/close', 'POST').then(function () {
						openChat(id);
						refreshList();
					});
				});
				actions.appendChild(close);
			} else {
				actions.appendChild(el('span', 'dastyar-badge', T.closed));
			}
			var del = el('button', 'button-link button-link-delete', T.delete);
			del.type = 'button';
			del.addEventListener('click', function () {
				if (window.confirm(T.confirm)) {
					api('admin/chats/' + id, 'DELETE').then(function () {
						current = 0;
						thread.textContent = '';
						thread.appendChild(el('p', 'dastyar-empty', T.pick));
						refreshList();
					});
				}
			});
			actions.appendChild(del);
			head.appendChild(actions);
			thread.appendChild(head);

			var box = el('div', 'dastyar-thread__messages');
			box.id = 'dastyar-box';
			thread.appendChild(box);
			addMessages(box, c.messages);

			if (c.status === 'open') {
				var form = el('form', 'dastyar-reply');
				var ta = el('textarea');
				ta.rows = 2;
				ta.placeholder = T.reply;
				ta.setAttribute('aria-label', T.reply);
				var send = el('button', 'button button-primary', T.send);
				send.type = 'submit';
				form.appendChild(ta);
				form.appendChild(send);
				form.addEventListener('submit', function (e) {
					e.preventDefault();
					var text = ta.value.trim();
					if (!text) {
						return;
					}
					send.disabled = true;
					api('admin/chats/' + id + '/reply', 'POST', { text: text }).then(function () {
						ta.value = '';
						return poll();
					}).catch(function (err) {
						window.alert(err.message);
					}).then(function () {
						send.disabled = false;
						ta.focus();
					});
				});
				ta.addEventListener('keydown', function (e) {
					if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
						form.requestSubmit();
					}
				});
				thread.appendChild(form);
				ta.focus();
			}
			box.scrollTop = box.scrollHeight;
			refreshList();
		}).catch(function (e) {
			thread.textContent = e.message;
		});
	}

	function poll() {
		var jobs = [refreshList()];
		var box = document.getElementById('dastyar-box');
		if (current && box) {
			var id = current;
			jobs.push(api('admin/chats/' + id + '?after=' + lastId).then(function (c) {
				if (id === current) {
					addMessages(box, c.messages);
				}
			}).catch(function () {}));
		}
		return Promise.all(jobs);
	}

	function loop() {
		window.clearTimeout(timer);
		timer = window.setTimeout(function () {
			(document.hidden ? Promise.resolve() : poll()).then(loop);
		}, 5000);
	}

	refreshList().then(function () {
		if (current) {
			openChat(current);
		} else {
			thread.appendChild(el('p', 'dastyar-empty', T.pick));
		}
		loop();
	});
}());
