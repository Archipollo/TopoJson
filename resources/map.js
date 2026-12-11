/* global d3, topojson */
( function () {

	var MAX_ZOOM = 60 / 13;

	// narrower maps may be zoomed further, to the same detail as at this width
	var FULL_WIDTH = 960;

	var TOOLTIP_OFFSET = 15;

	var files = {};

	function load( url ) {
		if ( !files[ url ] ) {
			files[ url ] = $.getJSON( url ).then( function ( data ) {
				return data;
			} );
		}
		return files[ url ];
	}

	function addAttribution( element, text ) {
		var $attribution = $( '<div>' ).addClass( 'ext-topojson-attribution' ),
			$button = $( '<button>' )
				.attr( { type: 'button', 'aria-label': text, 'aria-expanded': 'false' } )
				.text( 'i' )
				.on( 'click', function () {
					var open = !$attribution.hasClass( 'is-open' );
					$attribution.toggleClass( 'is-open', open );
					$button.attr( 'aria-expanded', String( open ) );
				} );

		$attribution
			.append( $( '<span>' ).text( text ), $button )
			.appendTo( element );
	}

	function draw( element, config, base, topology ) {
		var found = {},
			width = 0,
			height = 0,
			minScale = 0,
			pinned = null;

		var geometries = topology.objects[ config.placesObject ].geometries.filter( function ( geometry ) {
			var code = String( geometry.properties[ config.idKey ] );
			if ( !Object.prototype.hasOwnProperty.call( config.places, code ) ) {
				return false;
			}
			found[ code ] = true;
			return true;
		} );

		var missing = Object.keys( config.places ).filter( function ( code ) {
			return !found[ code ];
		} );
		if ( missing.length ) {
			mw.log.warn( 'TopoJson: no shape for ' + missing.join( ', ' ) );
		}

		var projection = d3.geo.mercator().center( config.center );
		var path = d3.geo.path().projection( projection );

		var svg = d3.select( element ).append( 'svg' );
		var group = svg.append( 'g' );

		var zoom = d3.behavior.zoom().on( 'zoom', function () {
			hideTooltip();
			var factor = d3.event.scale / minScale,
				translate = [
					clamp( d3.event.translate[ 0 ], width, factor ),
					clamp( d3.event.translate[ 1 ], height, factor )
				];
			zoom.translate( translate );
			projection.translate( translate ).scale( d3.event.scale );
			$( element ).toggleClass( 'is-zoomed', factor > 1.001 );
			redraw();
		} );
		svg.call( zoom );

		group.append( 'g' )
			.attr( 'class', 'ext-topojson-base' )
			.selectAll( 'path' )
			.data( topojson.feature( base, base.objects[ config.baseObject ] ).features )
			.enter().append( 'path' );

		var places = group.append( 'g' )
			.attr( 'class', 'ext-topojson-places' )
			.selectAll( 'path' )
			.data( topojson.feature( topology, {
				type: 'GeometryCollection',
				geometries: geometries
			} ).features )
			.enter().append( 'path' )
			.on( 'mouseover', hover )
			.on( 'mousemove', hover )
			.on( 'mouseout', function () {
				if ( !pinned ) {
					hideTooltip();
				}
			} )
			.on( 'click', function ( feature ) {
				d3.event.stopPropagation();
				var unpin = pinned === this;
				hideTooltip();
				if ( !unpin ) {
					showTooltip( this, feature, d3.mouse( element ) );
					pinned = this;
				}
			} );

		var $tooltip = $( '<div>' )
			.addClass( 'ext-topojson-tooltip' )
			.hide()
			.appendTo( element );

		if ( config.attribution ) {
			addAttribution( element, config.attribution );
		}

		function hover( feature ) {
			if ( !pinned ) {
				showTooltip( this, feature, d3.mouse( element ) );
			}
		}

		function showTooltip( shape, feature, mouse ) {
			var code = String( feature.properties[ config.idKey ] );

			places.classed( 'highlight', false );
			d3.select( shape ).classed( 'highlight', true );

			$tooltip.empty().append(
				$( '<div>' )
					.addClass( 'ext-topojson-tooltip-place' )
					.text( feature.properties[ config.nameKey ] || code ),
				$( '<ul>' ).append( config.places[ code ].map( function ( page ) {
					return $( '<li>' ).append(
						$( '<a>' ).attr( 'href', mw.util.getUrl( page ) ).text( page )
					);
				} ) )
			).show();

			var left = mouse[ 0 ] + TOOLTIP_OFFSET;
			if ( left + $tooltip.outerWidth() > width ) {
				left = mouse[ 0 ] - TOOLTIP_OFFSET - $tooltip.outerWidth();
			}
			var top = mouse[ 1 ] + TOOLTIP_OFFSET;
			if ( mouse[ 1 ] > height / 2 ) {
				top = mouse[ 1 ] - TOOLTIP_OFFSET - $tooltip.outerHeight();
			}
			$tooltip.css( { left: Math.max( 0, left ), top: top } );
		}

		function hideTooltip() {
			pinned = null;
			places.classed( 'highlight', false );
			$tooltip.hide();
		}

		function redraw() {
			group.selectAll( 'path' ).attr( 'd', path );
		}

		// keeps the map from being moved out of its box
		function clamp( position, size, factor ) {
			var half = size / 2 * factor;
			return Math.max( size - half, Math.min( half, position ) );
		}

		function reset() {
			projection.scale( minScale ).translate( [ width / 2, height / 2 ] );
			zoom.translate( projection.translate() ).scale( minScale );
			$( element ).removeClass( 'is-zoomed' );
			hideTooltip();
			redraw();
		}

		function resize() {
			var newWidth = element.clientWidth,
				newHeight = element.clientHeight;
			if ( !newWidth || ( newWidth === width && newHeight === height ) ) {
				return;
			}
			width = newWidth;
			height = newHeight;
			minScale = width / 2 * config.scale;

			svg.attr( 'width', width ).attr( 'height', height );
			zoom.scaleExtent( [
				minScale,
				minScale * MAX_ZOOM * Math.max( 1, FULL_WIDTH / width )
			] );
			reset();
		}

		$( element ).on( 'click', function ( event ) {
			if ( !$tooltip[ 0 ].contains( event.target ) ) {
				hideTooltip();
			}
		} );

		resize();
		// also draws maps which are hidden at first, e.g. in tabs
		new ResizeObserver( resize ).observe( element );
	}

	function init( element ) {
		if ( element.getAttribute( 'data-topojson-initialized' ) ) {
			return;
		}
		element.setAttribute( 'data-topojson-initialized', '1' );

		var config = JSON.parse( element.getAttribute( 'data-topojson' ) );

		$.when( load( config.baseUrl ), load( config.placesUrl ) ).then(
			function ( base, topology ) {
				draw( element, config, base, topology );
			},
			function () {
				$( element ).text( mw.msg( 'topojson-load-error' ) );
			}
		);
	}

	mw.hook( 'wikipage.content' ).add( function ( $content ) {
		$content.find( '.ext-topojson' ).addBack( '.ext-topojson' ).each( function () {
			init( this );
		} );
	} );
}() );
