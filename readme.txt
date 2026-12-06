=== Mappetta – Places Map for OpenStreetMap ===
Contributors: andresitaly
Tags: map, openstreetmap, leaflet, store locator, locations
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A map of all your places on OpenStreetMap. No Google account, no API key, no billing account.

== Description ==

**The plugin is free, and its built-in maps need no account.** It uses OpenStreetMap instead of Google Maps, so you do not need a Google Cloud account, an API key, or a credit card on file. The built-in map styles come from free community servers that ask for fair use (see *Is there a limit?* below).

Add your places (shops, venues, offices, tour dates, projects, anything with a location), and Mappetta shows them all on one map with clustered pins, a search box and filters by region.

*Mappetta* is Italian for "little map". The plugin was born to map the hundreds of town squares visited by a travelling toy library, replacing a Google-based store locator.

= Why not Google Maps? =

* **No billing account.** Google Maps requires a billing account and charges per map load beyond the free quota. Mappetta's built-in styles use free OpenStreetMap tiles under a fair-use policy, with no account and no invoice.
* **No API key** to create, restrict, rotate or leak.
* **Lighter pages.** Leaflet is bundled with the plugin (about 50 KB gzipped) and loads only on pages that show a map.
* **More private.** No Google scripts, no Google cookies on your visitors.

= Features =

* **Places** in their own admin section, with address, city, region, country, link and coordinates.
* **Find coordinates from the address** with one click (OpenStreetMap's Nominatim geocoder, called by your server).
* **Drag the pin or click on the map** to correct the point by hand.
* **CSV import**: hundreds of places at once, with updates instead of duplicates when you import the same file again.
* **Clustering**: nearby pins merge into numbered bubbles, so a map with a thousand places stays readable.
* **Search box and region filters** above the map, plus a "places / countries / regions" counter.
* **Block and shortcode**: the "Places Map (Mappetta)" block for the block editor, `[mappetta_map]` everywhere else (classic editor, widgets, page builders).
* **Map styles**: OpenStreetMap standard, Humanitarian, OpenTopoMap, or any tile server you like.
* **Places have no public URL**: they are not indexed by search engines and never create thin pages.
* **Accessible**: keyboard-friendly filters with `aria-pressed`, live result count, the mouse wheel does not hijack page scrolling.
* **Easy to restyle**: all colours are CSS custom properties.
* No jQuery, no build step, no tracking, no ads, no "pro" version.

= Shortcode =

`[mappetta_map]`

All options:

`[mappetta_map height="560" search="yes" filters="yes" stats="yes" fit="all" region=""]`

* `height` — map height in pixels (240–1200).
* `search`, `filters`, `stats` — `yes` or `no`.
* `fit` — `all` to fit every place, `main` to fit the country with most places (one faraway place will not zoom the map out to the whole world).
* `region` — show only one region, e.g. `region="Tuscany"`.

= Restyling =

Set any of these on `.mappetta` in your theme:

`--mappetta-accent`, `--mappetta-accent-text`, `--mappetta-text`, `--mappetta-muted`, `--mappetta-border`, `--mappetta-bg`, `--mappetta-radius`.

== External services ==

Mappetta relies on free, community-run OpenStreetMap services. This section explains exactly what is sent to them, and when.

**Map tiles (visitors' browsers).** Pages that contain a map load the map images (tiles) from the tile server selected in *Mappetta → Settings*. By default this is the OpenStreetMap Foundation's tile server (`tile.openstreetmap.org`). As with any image on the web, the visitor's browser sends its IP address, user agent and the page address (referrer) to that server. Nothing else is sent; the map sets no cookies.

* OpenStreetMap tiles — [Tile usage policy](https://operations.osmfoundation.org/policies/tiles/), [Privacy policy](https://osmfoundation.org/wiki/Privacy_Policy)
* If you choose "Humanitarian": tiles from OpenStreetMap France (`tile.openstreetmap.fr`) — [Terms](https://www.openstreetmap.fr/fonds-de-carte/)
* If you choose "OpenTopoMap": tiles from OpenTopoMap (`tile.opentopomap.org`) — [About and terms](https://opentopomap.org/about)
* If you set a custom tile server, its own terms apply.

**Geocoding (admin only).** When an editor presses *Find coordinates* on a place, your server sends the text of that place's address (name, street, city, region, country) to OpenStreetMap's Nominatim service (`nominatim.openstreetmap.org`) and receives the coordinates. It happens only on that click, never for visitors, never in bulk, at most once per second, and each result is cached for a month. No personal data is sent.

* Nominatim — [Usage policy](https://operations.osmfoundation.org/policies/nominatim/), [Privacy policy](https://osmfoundation.org/wiki/Privacy_Policy)

Mappetta adds a suggested paragraph to *Settings → Privacy → Policy Guide* describing the tile requests.

== Installation ==

1. Install and activate the plugin.
2. Go to **Mappetta → Add place**: type the name in the title and the address below, press **Find coordinates**, check the pin, publish. Or import many places at once from **Mappetta → Import CSV**.
3. Add the **Places Map (Mappetta)** block to a page, or the `[mappetta_map]` shortcode.

== Frequently Asked Questions ==

= Is it really free? Will I ever have to pay Google? =

The plugin is free, and Mappetta never uses Google Maps, so there is no Google bill, API key or billing account. The built-in map tiles come from OpenStreetMap and other community servers, which are free to use within their fair-use policies. If you switch to a custom tile provider, that provider's own terms and prices apply.

= Is there a limit? =

The free OpenStreetMap servers ask for fair use. That is plenty for the vast majority of websites. If your site has very heavy traffic, pick any other tile provider in *Mappetta → Settings* (many have free plans, and paid plans for higher traffic) — the plugin itself has no limits.

= Can I import a list of addresses without coordinates? =

Yes. They are imported and listed with "Missing — not on the map". Open each one and press *Find coordinates*. Mappetta does not geocode a whole file at once, because the free Nominatim service does not allow bulk geocoding. If you have many, add `lat` and `lng` columns to your file.

= What columns does the CSV need? =

Only `name` is required. Optional: `address`, `city`, `region`, `country`, `lat`, `lng`, `url` — in any order, separated by comma, semicolon or tab. A sample file is linked on the import page.

= Do the places get their own pages? =

No, on purpose. Places exist only to fill the map: they have no URL, are not in search results and are not indexed. If a place has a page elsewhere, put it in the *Link* field and its name becomes a link in the map popup.

= Does it work with the classic editor and page builders? =

Yes: use the `[mappetta_map]` shortcode. In the block editor use the block.

= Can I have more than one map on a page? =

Yes, each with its own options — for example one map per region.

= Does it work with caching and optimisation plugins? =

Yes. The scripts are standard WordPress scripts loaded in the footer only where a map is shown. If a JavaScript optimiser delays scripts, exclude `mappetta` from delaying.

== Screenshots ==

1. The map on the front end: clustered pins, the counter, the search box and the region filters.
2. One region selected: the map zooms to its places and a popup shows the details.
3. A place in the admin: press "Find coordinates", then drag the pin or click on the map to correct it.
4. CSV import: hundreds of places at once, with updates instead of duplicates.
5. The "Places Map (Mappetta)" block and its settings in the block editor.

== Changelog ==

= 1.0.0 =
* First public release.

== Upgrade Notice ==

= 1.0.0 =
First public release.

== Credits ==

* [Leaflet](https://leafletjs.com/) 1.9.4 — BSD 2-Clause licence. Source: https://github.com/Leaflet/Leaflet
* [Leaflet.markercluster](https://github.com/Leaflet/Leaflet.markercluster) 1.5.3 — MIT licence. Source: https://github.com/Leaflet/Leaflet.markercluster
* Map data © OpenStreetMap contributors, available under the Open Database License.
