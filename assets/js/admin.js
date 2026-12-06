/**
 * Mappetta — the "Location" box: the "Find coordinates" button and a small map
 * where the pin can be dragged or placed with a click.
 */
(function () {
	'use strict';

	var cfg = window.mappettaAdmin || {};
	var t = cfg.i18n || {};
	var box = document.getElementById('mappetta-admin-map');
	var button = document.getElementById('mappetta-geocode');
	var result = document.getElementById('mappetta-geocode-result');
	var latField = document.querySelector('[data-mappetta-coord="lat"]');
	var lngField = document.querySelector('[data-mappetta-coord="lng"]');

	if (!box || typeof L === 'undefined') { return; }

	var icon = L.icon({
		iconUrl: cfg.icon, iconRetinaUrl: cfg.icon2x, shadowUrl: cfg.shadow,
		iconSize: [25, 41], iconAnchor: [12, 41], shadowSize: [41, 41]
	});

	var lat = parseFloat(box.dataset.lat);
	var lng = parseFloat(box.dataset.lng);
	var hasPoint = !isNaN(lat) && !isNaN(lng);

	var map = L.map(box).setView(hasPoint ? [lat, lng] : [30, 0], hasPoint ? 13 : 2);

	L.tileLayer(cfg.tiles, { maxZoom: cfg.maxZoom || 19, attribution: cfg.attribution }).addTo(map);

	var pin = null;

	function write(a, o) {
		if (latField) { latField.value = Number(a).toFixed(6); }
		if (lngField) { lngField.value = Number(o).toFixed(6); }
	}

	function place(a, o, zoom) {
		if (pin) { map.removeLayer(pin); }

		pin = L.marker([a, o], { icon: icon, draggable: true, autoPan: true }).addTo(map);
		pin.on('dragend', function () {
			var p = pin.getLatLng();
			write(p.lat, p.lng);
		});

		map.setView([a, o], zoom || map.getZoom());
		write(a, o);
	}

	if (hasPoint) { place(lat, lng, 13); }

	/* If the geocoder is slightly off, a click puts the pin where it belongs. */
	map.on('click', function (e) { place(e.latlng.lat, e.latlng.lng); });

	/* Typing coordinates by hand moves the pin too. */
	function fromFields() {
		var a = parseFloat(String(latField.value).replace(',', '.'));
		var o = parseFloat(String(lngField.value).replace(',', '.'));
		if (!isNaN(a) && !isNaN(o) && a >= -90 && a <= 90 && o >= -180 && o <= 180) {
			if (pin) { map.removeLayer(pin); pin = null; }
			pin = L.marker([a, o], { icon: icon, draggable: true }).addTo(map);
			pin.on('dragend', function () { var p = pin.getLatLng(); write(p.lat, p.lng); });
			map.setView([a, o], Math.max(map.getZoom(), 10));
		}
	}

	if (latField && lngField) {
		latField.addEventListener('change', fromFields);
		lngField.addEventListener('change', fromFields);
	}

	function say(text, ok) {
		result.textContent = text;
		result.className = 'mappetta-geocode-result' + (ok === true ? ' is-ok' : ok === false ? ' is-error' : '');
	}

	function value(id) {
		var f = document.getElementById(id);
		return f ? f.value.trim() : '';
	}

	if (!button) { return; }

	button.addEventListener('click', function () {
		var body = new URLSearchParams({
			action: 'mappetta_geocode',
			nonce: cfg.nonce,
			name: value('title'),
			address: value('mappetta_address'),
			city: value('mappetta_city'),
			region: value('mappetta_region'),
			country: value('mappetta_country')
		});

		if (!value('title') && !value('mappetta_address') && !value('mappetta_city')) {
			say(t.needName || '', false);
			return;
		}

		button.disabled = true;
		say(t.searching || '…');

		fetch(cfg.ajax, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		})
			.then(function (r) { return r.json(); })
			.then(function (r) {
				button.disabled = false;

				if (!r || !r.success) {
					say((r && r.data && r.data.message) || t.failed || '', false);
					return;
				}

				place(r.data.lat, r.data.lng, 15);
				say(r.data.message, true);
			})
			.catch(function () {
				button.disabled = false;
				say(t.failed || '', false);
			});
	});
})();
