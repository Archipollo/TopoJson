<?php

namespace MediaWiki\Extension\TopoJson;

use MediaWiki\Config\Config;
use MediaWiki\Hook\ParserFirstCallInitHook;
use MediaWiki\Html\Html;
use MediaWiki\Json\FormatJson;
use Parser;
use PPFrame;

class Hooks implements ParserFirstCallInitHook {

	/** Seconds after which a page with a map is parsed again to pick up new data */
	private const CACHE_EXPIRY = 3600;

	/** Matches the default of $smwgQMaxInlineLimit */
	private const DEFAULT_LIMIT = 500;

	private Config $config;

	public function __construct( Config $mainConfig ) {
		$this->config = $mainConfig;
	}

	/**
	 * @param Parser $parser
	 */
	public function onParserFirstCallInit( $parser ) {
		$parser->setHook( 'topojson', [ $this, 'render' ] );
	}

	/**
	 * Render <topojson map="…" property="…" limit="…">query</topojson>
	 *
	 * @param string|null $input SMW query condition
	 * @param array $args Tag attributes
	 * @param Parser $parser
	 * @param PPFrame $frame
	 *
	 * @return string HTML
	 */
	public function render( $input, array $args, Parser $parser, PPFrame $frame ): string {
		$mapName = trim( $args['map'] ?? 'austria' );
		$map = $this->config->get( 'TopoJsonMaps' )[$mapName] ?? null;
		if ( $map === null ) {
			return $this->error( 'topojson-error-map', $mapName );
		}

		// expand templates, parameters and magic words such as {{PAGENAME}}
		$condition = trim( $parser->recursivePreprocess( $input ?? '', $frame ) );
		if ( $condition === '' ) {
			return $this->error( 'topojson-error-query' );
		}

		$property = trim( $args['property'] ?? $map['property'] ?? '' );
		if ( $property === '' ) {
			return $this->error( 'topojson-error-property' );
		}

		$limit = (int)( $args['limit'] ?? self::DEFAULT_LIMIT );
		if ( $limit < 1 ) {
			$limit = self::DEFAULT_LIMIT;
		}

		$result = ( new PlaceQuery() )->run( $condition, $property, $limit );
		if ( $result['failed'] ) {
			return $this->error( 'topojson-error-failed' );
		}

		$output = $parser->getOutput();
		$output->addModuleStyles( [ 'ext.topojson.styles' ] );
		$output->addModules( [ 'ext.topojson' ] );
		$output->updateCacheExpiry( self::CACHE_EXPIRY );

		$data = [
			'baseUrl' => $this->getFileUrl( $map['baseFile'] ),
			'baseObject' => $map['baseObject'],
			'placesUrl' => $this->getFileUrl( $map['placesFile'] ),
			'placesObject' => $map['placesObject'],
			'idKey' => $map['idKey'],
			'nameKey' => $map['nameKey'],
			'center' => $map['center'],
			'scale' => $map['scale'],
			'places' => (object)$result['places'],
		];

		$html = Html::element( 'div', [
			'class' => 'ext-topojson',
			'data-topojson' => FormatJson::encode( $data ),
		] );

		if ( $result['truncated'] ) {
			$html .= $this->error( 'topojson-truncated', (string)$limit );
		}

		return $html;
	}

	/**
	 * File names refer to the json directory of this extension,
	 * paths and URLs are used as they are.
	 */
	private function getFileUrl( string $file ): string {
		if ( preg_match( '!^(https?:)?/!', $file ) ) {
			return $file;
		}

		return $this->config->get( 'ExtensionAssetsPath' ) . '/TopoJson/json/' . $file;
	}

	private function error( string $message, string ...$params ): string {
		return Html::errorBox(
			wfMessage( $message )->plaintextParams( ...$params )->inContentLanguage()->escaped()
		);
	}
}
