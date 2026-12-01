# TopoJson

MediaWiki extension which shows a map of the places that have pages matching a
[Semantic MediaWiki](https://www.semantic-mediawiki.org/) query. Places with
results are drawn on top of a base map; hovering or clicking a place lists the
pages with links.

Requires MediaWiki 1.43+ and Semantic MediaWiki.

## Installation

Put the extension in `extensions/TopoJson` and add to `LocalSettings.php`:

```php
wfLoadExtension( 'TopoJson' );
```

## Usage

Write the query condition between the tags:

```
<topojson map="austria" property="GKZ">[[Category:Initiative]]</topojson>
```

| Attribute  | Default                    | Meaning                                        |
|------------|----------------------------|------------------------------------------------|
| `map`      | `austria`                  | One of the maps in `$wgTopoJsonMaps`           |
| `property` | `property` of the map      | Property which holds the place code            |
| `limit`    | `500`                      | Maximum number of pages                        |

* `property` can be a property chain. If the code is stored on the municipality
  page and the queried pages link to it with `Municipality`, use
  `property="Municipality.GKZ"`.
* A page may have several codes.
* Templates, parameters and magic words in the query are expanded.
* `limit` cannot exceed `$smwgQMaxInlineLimit`.
* The map is updated when the page is parsed again: after an hour at the latest,
  or at once with `?action=purge`.
* Codes without a matching shape are reported in the browser console (with
  `?debug=true`).

The bundled map `austria` uses the Austrian municipality codes (GKZ) as of 2021,
including the Viennese districts. `90001` stands for Vienna as a whole.

## Colours

In `MediaWiki:Common.css`:

```css
.ext-topojson {
	--topojson-fill: #6a51a3;       /* places with results */
	--topojson-highlight: #ffa500;  /* selected place */
	--topojson-border: #fff;        /* borders of places */
	--topojson-outline: #000;       /* borders of the base map */
	--topojson-background: #fff;    /* fill of the base map */
}
```

## Adding a map

A map needs two [TopoJSON](https://github.com/topojson/topojson) files in
longitude/latitude coordinates: one for the background and one with a shape per
place, each with a code and a name in its `properties`.

```php
$wgTopoJsonMaps['example'] = [
	'baseFile' => '/maps/example-states.json',
	'baseObject' => 'states',          // key in "objects" of the base file
	'placesFile' => '/maps/example-places.json',
	'placesObject' => 'places',        // key in "objects" of the places file
	'idKey' => 'code',                 // property matched against the query result
	'nameKey' => 'name',               // property shown in the tooltip
	'property' => 'Place code',        // default wiki property
	'center' => [ 10.0, 51.0 ],        // longitude, latitude
	'scale' => 5,                      // multiplied with the height of the map
];
```

File names without a leading `/` or `https://` refer to the `json` directory of
the extension. The width of a map is always twice its height.

## Credits

Written by Tobias Haider for
[bedarfsverkehr.at](https://www.bedarfsverkehr.at/); this version removes the
parts specific to that wiki. Licensed under GPL-2.0.

Bundled libraries: [D3](https://d3js.org/) 3.4.11 and TopoJSON 1.4.4.

The origin of the boundary files in `json/` is not documented. Check it, and add
the required attribution, before redistributing them.
