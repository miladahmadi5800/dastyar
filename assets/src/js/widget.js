/**
 * Dastyar chat widget. Vanilla JS, no dependencies.
 * Config comes from window.dastyarConfig (no secrets in it).
 */
(function () {
	'use strict';

	var C = window.dastyarConfig;
	if (!C || document.getElementById('dastyar')) {
		return;
	}
	// Where to show: a [dastyar] box in the page wins; otherwise the floating button
	// (automatic, or asked for by [dastyar_button]).
	var host = null;
	var floating = !!C.auto;
	Array.prototype.forEach.call(document.querySelectorAll('.dastyar-embed'), function (e) {
		if (e.getAttribute('data-mode') === 'floating') {
			floating = true;
		} else if (!host) {
			host = e;
		}
	});
	if (!host && !floating) {
		return;
	}
	var INLINE = !!host;
	var T = C.i18n;
	var KEY = 'dastyar:v1';
	var started = Date.now();
	var history = [];      // bot conversation for context [{from,text}]
	var live = null;       // {id, token, lastId, since, warned}
	var timer = null;
	var busy = false;
	var opened = false;

	/* ---------- storage (may be unavailable: private mode, blocked cookies) ---------- */
	function load() {
		try {
			return JSON.parse(window.localStorage.getItem(KEY) || 'null');
		} catch (e) {
			return null;
		}
	}
	function save() {
		try {
			window.localStorage.setItem(KEY, JSON.stringify({ log: log.slice(-40), live: live, seen: true }));
		} catch (e) { /* ignore */ }
	}
	var log = []; // rendered messages to restore [{from,text,links}]

	/* ---------- DOM helpers ---------- */
	function el(tag, attrs, kids) {
		var n = document.createElement(tag);
		if (attrs) {
			Object.keys(attrs).forEach(function (k) {
				if (k === 'text') {
					n.textContent = attrs[k];
				} else if (k === 'class') {
					n.className = attrs[k];
				} else if (k.slice(0, 2) === 'on') {
					n.addEventListener(k.slice(2), attrs[k]);
				} else {
					n.setAttribute(k, attrs[k]);
				}
			});
		}
		(kids || []).forEach(function (c) {
			if (c) {
				n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
			}
		});
		return n;
	}

	var ICON_CHAT = '<svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 3C6.5 3 2 6.9 2 11.7c0 2.4 1.1 4.6 3 6.2L4.2 21a.6.6 0 0 0 .8.7l3.9-1.7c1 .3 2 .4 3.1.4 5.5 0 10-3.9 10-8.7S17.5 3 12 3Zm-4.5 9.9a1.3 1.3 0 1 1 0-2.6 1.3 1.3 0 0 1 0 2.6Zm4.5 0a1.3 1.3 0 1 1 0-2.6 1.3 1.3 0 0 1 0 2.6Zm4.5 0a1.3 1.3 0 1 1 0-2.6 1.3 1.3 0 0 1 0 2.6Z"/></svg>';
	var ICON_CLOSE = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>';
	var ICON_SEND = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3.4 20.4 21 12 3.4 3.6 3.3 10l12.6 2-12.6 2z"/></svg>';

	/* Turn plain text into nodes: line breaks + safe http(s) links. Never uses innerHTML for content. */
	function rich(text) {
		var frag = document.createDocumentFragment();
		String(text || '').split(/\n/).forEach(function (line, i) {
			if (i) {
				frag.appendChild(document.createElement('br'));
			}
			line.split(/(https?:\/\/[^\s<>"']+)/g).forEach(function (part, j) {
				if (j % 2) {
					frag.appendChild(el('a', { href: part, target: '_blank', rel: 'noopener nofollow', text: part.replace(/^https?:\/\//, '').replace(/\/$/, '') }));
				} else if (part) {
					frag.appendChild(document.createTextNode(part));
				}
			});
		});
		return frag;
	}

	/* ---------- build ---------- */
	var root = el('div', { id: 'dastyar', class: 'dastyar ' + (INLINE ? 'dastyar--inline is-open' : 'dastyar--' + C.position) + (C.rtl ? ' is-rtl' : ''), dir: C.rtl ? 'rtl' : 'ltr' });
	var launcher = el('button', { type: 'button', class: 'dastyar__launcher', 'aria-label': T.open, 'aria-expanded': 'false', 'aria-controls': 'dastyar-panel' });
	launcher.innerHTML = ICON_CHAT; // static SVG, no user data
	var dot = el('span', { class: 'dastyar__dot', hidden: '' });
	launcher.appendChild(dot);

	var avatar = C.avatar ? el('img', { class: 'dastyar__avatar', src: C.avatar, alt: '', width: '40', height: '40', loading: 'lazy', decoding: 'async' }) : el('span', { class: 'dastyar__avatar dastyar__avatar--icon', 'aria-hidden': 'true' });
	if (!C.avatar) {
		avatar.innerHTML = ICON_CHAT;
	}
	var closeBtn = el('button', { type: 'button', class: 'dastyar__close', 'aria-label': T.close });
	closeBtn.innerHTML = ICON_CLOSE;

	var msgs = el('div', { class: 'dastyar__messages', role: 'log', 'aria-live': 'polite', 'aria-relevant': 'additions' });
	var input = el('textarea', { class: 'dastyar__input', rows: '1', maxlength: '500', placeholder: T.placeholder, 'aria-label': T.placeholder });
	var sendBtn = el('button', { type: 'submit', class: 'dastyar__send', 'aria-label': T.send });
	sendBtn.innerHTML = ICON_SEND;
	var form = el('form', { class: 'dastyar__form' }, [input, sendBtn]);
	var quick = el('div', { class: 'dastyar__quick', role: 'group', 'aria-label': T.suggest });
	function fillQuick() {
		quick.textContent = '';
		if (live) {
			quick.hidden = true;
			return;
		}
		quick.hidden = false;
		(C.quick || []).forEach(function (q) {
			quick.appendChild(el('button', { type: 'button', class: 'dastyar__chip', text: q, onclick: function () { ask(q); } }));
		});
		if (C.human) {
			quick.appendChild(el('button', { type: 'button', class: 'dastyar__chip dastyar__chip--human', text: C.human, onclick: function () { handoff(); } }));
		}
		quick.hidden = !quick.childNodes.length;
	}

	var panel = el('div', INLINE ? { id: 'dastyar-panel', class: 'dastyar__panel', role: 'region', 'aria-labelledby': 'dastyar-title' } : { id: 'dastyar-panel', class: 'dastyar__panel', role: 'dialog', 'aria-modal': 'false', 'aria-labelledby': 'dastyar-title', hidden: '' }, [
		el('div', { class: 'dastyar__head' }, [
			avatar,
			el('div', { class: 'dastyar__heading' }, [
				el('strong', { id: 'dastyar-title', text: C.title }),
				C.subtitle ? el('span', { text: C.subtitle }) : null
			]),
			INLINE ? null : closeBtn
		]),
		msgs,
		quick,
		form
	]);

	root.appendChild(panel);
	if (!INLINE) {
		root.appendChild(launcher);
	}

	/* ---------- messages ---------- */
	function scroll() {
		msgs.scrollTop = msgs.scrollHeight;
	}

	function bubble(from, text, links, keep, agent) {
		var b = el('div', { class: 'dastyar__msg dastyar__msg--' + from });
		if (from === 'agent') {
			var who = el('span', { class: 'dastyar__who' });
			if (agent && agent.photo) {
				who.appendChild(el('img', { src: agent.photo, alt: '', width: '22', height: '22', loading: 'lazy' }));
			}
			who.appendChild(document.createTextNode(agent && agent.name ? agent.name : T.agent));
			b.appendChild(who);
		}
		var body = el('div', { class: 'dastyar__text' });
		body.appendChild(rich(text));
		b.appendChild(body);
		if (links && links.length) {
			var ul = el('ul', { class: 'dastyar__links', 'aria-label': T.more });
			links.forEach(function (l) {
				ul.appendChild(el('li', null, [
					el('a', { href: l.url, text: l.title }),
					l.note ? el('span', { class: 'dastyar__note', text: l.note }) : null
				]));
			});
			b.appendChild(ul);
		}
		msgs.appendChild(b);
		if (keep !== false) {
			log.push({ from: from, text: text, links: links || [], agent: agent || null });
			save();
		}
		scroll();
		return b;
	}

	function chips(list, onPick) {
		var wrap = el('div', { class: 'dastyar__chips' });
		list.forEach(function (label) {
			wrap.appendChild(el('button', {
				type: 'button',
				class: 'dastyar__chip',
				text: label,
				onclick: function () {
					wrap.remove();
					onPick(label);
				}
			}));
		});
		msgs.appendChild(wrap);
		scroll();
		return wrap;
	}

	function humanChip() {
		if (!C.human) {
			return;
		}
		var w = chips([C.human], function () {
			handoff();
		});
		w.classList.add('dastyar__chips--human');
	}

	function linkButtons(links) {
		var row = el('div', { class: 'dastyar__channels' });
		links.forEach(function (l) {
			row.appendChild(el('a', {
				href: l.url,
				class: 'dastyar__cbtn dastyar__cbtn--' + l.key,
				target: /^(tel|mailto):/.test(l.url) ? '_self' : '_blank',
				rel: 'noopener',
				text: l.label
			}));
		});
		return row;
	}

	/* Ways to reach a person: each operator with their messengers, then the business's own channels. */
	function contactLinks(intro) {
		var ops = C.operators || [];
		var chans = C.channels || [];
		if (!ops.length && !chans.length) {
			return;
		}
		var box = el('div', { class: 'dastyar__contact' }, [el('p', { text: ops.length ? T.team : intro })]);
		ops.forEach(function (o) {
			var pic = o.photo ? el('img', { class: 'dastyar__op-photo', src: o.photo, alt: '', width: '40', height: '40', loading: 'lazy' }) : el('span', { class: 'dastyar__op-photo dastyar__op-photo--letter', 'aria-hidden': 'true', text: o.name.charAt(0) });
			box.appendChild(el('div', { class: 'dastyar__op' }, [
				pic,
				el('div', { class: 'dastyar__op-body' }, [
					el('strong', { text: o.name }),
					o.title ? el('span', { class: 'dastyar__op-title', text: o.title }) : null,
					linkButtons(o.links)
				])
			]));
		});
		if (chans.length) {
			if (ops.length) {
				box.appendChild(el('p', { text: T.otherWays }));
			}
			box.appendChild(linkButtons(chans));
		}
		msgs.appendChild(box);
		scroll();
	}

	var typing = null;
	function setTyping(on) {
		if (on && !typing) {
			typing = el('div', { class: 'dastyar__msg dastyar__msg--bot dastyar__typing', 'aria-label': T.typing }, [el('span'), el('span'), el('span')]);
			msgs.appendChild(typing);
			scroll();
		} else if (!on && typing) {
			typing.remove();
			typing = null;
		}
	}

	/* ---------- network ---------- */
	function api(path, opts) {
		opts = opts || {};
		var headers = { 'Content-Type': 'application/json' };
		if (live && live.token) {
			headers['X-Dastyar-Token'] = live.token;
		}
		return fetch(C.api + path, {
			method: opts.method || 'GET',
			headers: headers,
			body: opts.body ? JSON.stringify(opts.body) : undefined,
			credentials: 'omit',
			cache: 'no-store'
		}).then(function (r) {
			return r.json().catch(function () {
				return {};
			}).then(function (data) {
				if (!r.ok) {
					var err = new Error(data && data.message ? data.message : T.error);
					err.status = r.status;
					throw err;
				}
				return data;
			});
		});
	}

	/* ---------- bot ---------- */
	function ask(text) {
		if (busy) {
			return;
		}
		busy = true;
		Array.prototype.forEach.call(msgs.querySelectorAll('.dastyar__chips'), function (c) {
			c.remove();
		});
		bubble('user', text);
		history.push({ from: 'user', text: text });
		setTyping(true);
		api('ask', { method: 'POST', body: { message: text, history: history.slice(-6, -1) } }).then(function (r) {
			setTyping(false);
			if (r.type === 'handoff') {
				handoff();
				return;
			}
			bubble('bot', r.text, r.links);
			history.push({ from: 'bot', text: r.text });
			if (r.type === 'nomatch' || r.type === 'answer_handoff') {
				humanChip();
			}
		}).catch(function (e) {
			setTyping(false);
			bubble('bot', e.message || T.error, null, false);
		}).then(function () {
			busy = false;
		});
	}

	/* ---------- person ---------- */
	function handoff() {
		if (live) {
			return;
		}
		if (!C.live) {
			contactLinks(T.otherWays);
			return;
		}
		bubble('bot', T.handoff, null, false);
		var name = el('input', { type: 'text', required: '', autocomplete: 'name', maxlength: '80', placeholder: T.name, 'aria-label': T.name });
		var phone = el('input', { type: 'tel', required: '', autocomplete: 'tel', inputmode: 'tel', maxlength: '30', dir: 'ltr', placeholder: T.phone, 'aria-label': T.phone });
		var hp = el('input', { type: 'text', name: 'website', tabindex: '-1', autocomplete: 'off', class: 'dastyar__hp', 'aria-hidden': 'true' });
		var submit = el('button', { type: 'submit', class: 'dastyar__primary', text: T.start });
		var back = el('button', { type: 'button', class: 'dastyar__ghost', text: T.cancel });
		var err = el('p', { class: 'dastyar__err', role: 'alert' });
		var f = el('form', { class: 'dastyar__lead' }, [name, phone, hp, err, el('div', { class: 'dastyar__row' }, [submit, back])]);
		back.addEventListener('click', function () {
			f.remove();
			contactLinks(T.otherWays);
		});
		f.addEventListener('submit', function (ev) {
			ev.preventDefault();
			submit.disabled = true;
			err.textContent = '';
			api('chats', {
				method: 'POST',
				body: {
					name: name.value,
					phone: phone.value,
					website: hp.value,
					elapsed: Math.round((Date.now() - started) / 1000),
					page: window.location.href,
					transcript: log.filter(function (m) {
						return m.from === 'user' || m.from === 'bot';
					}).slice(-30)
				}
			}).then(function (r) {
				live = { id: r.id, token: r.token, lastId: r.lastId || 0, since: Date.now(), warned: false };
				fillQuick();
				f.remove();
				bubble('system', T.connected);
				save();
				poll(true);
			}).catch(function (e) {
				submit.disabled = false;
				err.textContent = e.message || T.error;
			});
		});
		msgs.appendChild(f);
		scroll();
		name.focus();
	}

	function sendLive(text) {
		bubble('user', text);
		api('chats/' + live.id + '/messages', { method: 'POST', body: { text: text } }).catch(function (e) {
			bubble('bot', e.message || T.error, null, false);
			if (e.status === 409 || e.status === 403) {
				ended();
			}
		});
	}

	function ended() {
		stopPoll();
		live = null;
		fillQuick();
		save();
		chips([T.newChat], function () {
			reset();
		});
	}

	function reset() {
		stopPoll();
		live = null;
		log = [];
		history = [];
		msgs.textContent = '';
		save();
		fillQuick();
		welcome();
	}

	function stopPoll() {
		if (timer) {
			window.clearTimeout(timer);
			timer = null;
		}
	}

	function poll(now) {
		stopPoll();
		if (!live) {
			return;
		}
		var delay = document.hidden ? 30000 : (opened ? 4000 : 15000);
		timer = window.setTimeout(function () {
			if (!live) {
				return;
			}
			api('chats/' + live.id + '/messages?after=' + live.lastId).then(function (r) {
				(r.messages || []).forEach(function (m) {
					live.lastId = Math.max(live.lastId, m.id);
					if (m.from === 'agent') {
						bubble('agent', m.text, null, true, m.agent);
						if (!opened) {
							dot.hidden = false;
						}
					}
				});
				if (!r.replied && !live.warned && Date.now() - live.since > C.wait * 60000) {
					live.warned = true;
					contactLinks(T.noReply);
				}
				save();
				if (r.status === 'closed') {
					bubble('system', T.closed, null, false);
					ended();
					return;
				}
				poll();
			}).catch(function (e) {
				if (e.status === 403) {
					ended();
					return;
				}
				poll();
			});
		}, now ? 1500 : delay);
	}

	/* ---------- open / close ---------- */
	function welcome() {
		bubble('bot', C.welcome, null, false);
	}

	function open() {
		opened = true;
		panel.hidden = false;
		root.classList.add('is-open');
		launcher.setAttribute('aria-expanded', 'true');
		launcher.setAttribute('aria-label', T.close);
		dot.hidden = true;
		if (teaser) {
			teaser.remove();
			teaser = null;
		}
		if (!msgs.childNodes.length) {
			welcome();
		}
		scroll();
		input.focus();
		if (live) {
			poll(true);
		}
	}

	function close() {
		if (INLINE) {
			return;
		}
		opened = false;
		panel.hidden = true;
		root.classList.remove('is-open');
		launcher.setAttribute('aria-expanded', 'false');
		launcher.setAttribute('aria-label', T.open);
		launcher.focus();
	}

	launcher.addEventListener('click', function () {
		if (opened) {
			close();
		} else {
			open();
		}
	});
	closeBtn.addEventListener('click', close);
	root.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && opened) {
			close();
		}
	});
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var text = input.value.trim();
		if (!text) {
			return;
		}
		input.value = '';
		input.style.height = '';
		if (live) {
			sendLive(text);
		} else {
			ask(text);
		}
	});
	input.addEventListener('keydown', function (e) {
		if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
			e.preventDefault();
			form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true }));
		}
	});
	input.addEventListener('input', function () {
		input.style.height = '';
		input.style.height = Math.min(input.scrollHeight, 120) + 'px';
	});
	document.addEventListener('visibilitychange', function () {
		if (live && !document.hidden) {
			poll(true);
		}
	});

	/* ---------- restore + mount ---------- */
	var state = load();
	if (state) {
		live = state.live || null;
		(state.log || []).forEach(function (m) {
			bubble(m.from, m.text, m.links, false, m.agent);
			log.push(m);
			if (m.from === 'user' || m.from === 'bot') {
				history.push({ from: m.from, text: m.text });
			}
		});
	}

	fillQuick();

	var teaser = null;
	if (!INLINE && C.hint && !(state && state.seen)) {
		teaser = el('button', { type: 'button', class: 'dastyar__teaser', text: C.hint, onclick: open });
		root.appendChild(teaser);
		window.setTimeout(function () {
			if (teaser) {
				teaser.classList.add('is-visible');
			}
		}, 2500);
		save();
	}

	if (INLINE) {
		host.appendChild(root);
		opened = true;
		if (!msgs.childNodes.length) {
			welcome();
		}
		scroll();
	} else {
		document.body.appendChild(root);
	}
	if (live) {
		poll();
	}
}());
