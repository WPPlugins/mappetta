/**
 * Mappetta — the public map.
 *
 * Leaflet + OpenStreetMap tiles: no Google, no API key. The places are already
 * in the page (window.mappettaData), so the map draws without extra requests.
 * Every [data-mappetta] box on the page becomes an independent map.
 */
(function () {
	'use strict';

	var cfg = window.mappettaMap || {};
	var all = window.mappettaData;

	if (typeof L === 'undefined' || !Array.isArray(all)) { return; }

	var icon = L.icon({
		iconUrl: cfg.icon,
		iconRetinaUrl: cfg.icon2x,
		shadowUrl: cfg.shadow,
		iconSize: [25, 41],
		iconAnchor: [12, 41],
		popupAnchor: [1, -34],
		shadowSize: [41, 41]
	});

	function esc(value) {
		var span = document.createElement('span');
		span.textContent = value == null ? '' : String(value);
		return span.innerHTML;
	}

	function safeUrl(value) {
		return /^https?:\/\//i.test(String(value || '')) ? String(value) : '';
	}

	function popup(p) {
		var url = safeUrl(p.u);
		var name = url
			? '<a href="' + esc(url) + '">' + esc(p.n) + '</a>'
			: esc(p.n);
		var html = '<strong class="mappetta__popup-name">' + name + '</strong>';
		var line1 = [p.d, p.c].filter(Boolean).join(', ');
		var line2 = [p.r, p.s].filter(Boolean).join(' · ');

		if (line1) { html += '<span>' + esc(line1) + '</span>'; }
		if (line2) { html += '<span>' + esc(line2) + '</span>'; }

		return '<div class="mappetta__popup">' + html + '</div>';
	}

	/* The country holding most places: with fit="main" one far-away place
	   does not zoom the map out to half the world. The others stay reachable. */
	function mainCountry(rows) {
		var count = {};
		var best = null;

		rows.forEach(function (p) {
			var c = p.s || '';
			count[c] = (count[c] || 0) + 1;
			if (best === null || count[c] > count[best]) { best = c; }
		});

		return best;
	}

	function setup(box) {
		var holder = box.querySelector('[data-mappetta-map]');

		if (!holder || holder.dataset.mappettaReady) { return; }

		holder.dataset.mappettaReady = '1';

		var fixedRegion = box.dataset.region || '';
		var fit = box.dataset.fit === 'main' ? 'main' : 'all';
		var data = fixedRegion
			? all.filter(function (p) { return String(p.r).toLowerCase() === fixedRegion.toLowerCase(); })
			: all.slice();

		var map = L.map(holder, {
			scrollWheelZoom: false /* the wheel scrolls the page until the map is clicked */
		});

		L.tileLayer(cfg.tiles, {
			maxZoom: cfg.maxZoom || 19,
			attribution: cfg.attribution
		}).addTo(map);

		map.on('click focus', function () { map.scrollWheelZoom.enable(); });
		map.on('mouseout blur', function () { map.scrollWheelZoom.disable(); });

		var group = L.markerClusterGroup({
			showCoverageOnHover: false,
			maxClusterRadius: 48,
			spiderfyOnMaxZoom: true
		});

		map.addLayer(group);

		function draw(rows) {
			group.clearLayers();
			group.addLayers(rows.map(function (p) {
				return L.marker([p.a, p.o], { icon: icon, title: p.n, alt: p.n })
					.bindPopup(popup(p));
			}));
		}

		function frame(rows) {
			if (!rows.length) { return; }

			var use = rows;

			if (fit === 'main') {
				var home = mainCountry(rows);
				var inside = rows.filter(function (p) { return (p.s || '') === home; });
				if (inside.length) { use = inside; }
			}

			if (use.length === 1) {
				map.setView([use[0].a, use[0].o], 13);
				return;
			}

			map.fitBounds(L.latLngBounds(use.map(function (p) { return [p.a, p.o]; })), {
				padding: [30, 30],
				maxZoom: 13
			});
		}

		draw(data);
		frame(data);

		/* --- search and region filters ---------------------------------- */
		var search = box.querySelector('[data-mappetta-search]');
		var buttons = box.querySelectorAll('[data-mappetta-region]');
		var more = box.querySelector('[data-mappetta-more]');
		var status = box.querySelector('[data-mappetta-status]');
		var counter = box.querySelector('[data-mappetta-count]');
		var reset = box.querySelector('[data-mappetta-reset]');
		var none = box.querySelector('[data-mappetta-none]');
		var region = '';
		var timer;

		function select(button) {
			Array.prototype.forEach.call(buttons, function (b) {
				var on = b === button;
				b.classList.toggle('is-selected', on);
				b.setAttribute('aria-pressed', on ? 'true' : 'false');
			});
		}

		function apply() {
			var text = search ? search.value.trim().toLowerCase() : '';
			var rows = data.filter(function (p) {
				if (region && p.r !== region) { return false; }
				if (text) {
					var hay = [p.n, p.c, p.d].join(' ').toLowerCase();
					if (hay.indexOf(text) === -1) { return false; }
				}
				return true;
			});

			draw(rows);

			if (counter) { counter.textContent = rows.length.toLocaleString(); }
			if (status) { status.hidden = !(text || region); }
			if (none) { none.hidden = rows.length > 0; }

			frame(rows);
		}

		if (more) {
			var label = more.textContent.trim();

			more.addEventListener('click', function () {
				var open = more.getAttribute('aria-expanded') === 'true';

				Array.prototype.forEach.call(box.querySelectorAll('.is-tail'), function (b) {
					b.hidden = open;
				});

				more.setAttribute('aria-expanded', open ? 'false' : 'true');
				more.textContent = open ? label : ((cfg.i18n && cfg.i18n.showLess) || 'Show less');
			});
		}

		if (search) {
			search.addEventListener('input', function () {
				clearTimeout(timer);
				timer = setTimeout(apply, 180);
			});
		}

		Array.prototype.forEach.call(buttons, function (b) {
			b.addEventListener('click', function () {
				region = b.dataset.mappettaRegion || '';
				select(b);
				apply();
			});
		});

		if (reset) {
			reset.addEventListener('click', function () {
				region = '';
				if (search) { search.value = ''; }
				select(buttons[0]);
				apply();
			});
		}
	}

	function init() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-mappetta]'), setup);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
