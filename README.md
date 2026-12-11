# TopoJson

MediaWiki extension which shows a map of the places that have pages matching a
Semantic MediaWiki query. Requires MediaWiki 1.43+ and Semantic MediaWiki.

```php
wfLoadExtension( 'TopoJson' );
```

## Usage

```
<topojson map="austria" property="GKZ">[[Category:Initiative]]</topojson>
```

All attributes are optional: `map` defaults to `austria`, `property` to the one
of the map and `limit` to 500.

To work with place names instead of codes:

```
{{#topojson-names:austria}}
{{#topojson-codes:Graz,Linz|austria}}
{{#topojson-unknown:Graz,Linz|austria}}
```

They return all names, the codes of the given names, and a warning for unknown
names.

Colours can be changed in `MediaWiki:Common.css`:

```css
.ext-topojson {
	--topojson-fill: #6a51a3;
	--topojson-highlight: #ffa500;
	--topojson-outline: #bfbfbf;
}
```

Boundaries: Statistik Austria - data.statistik.gv.at (CC BY 4.0), simplified.
