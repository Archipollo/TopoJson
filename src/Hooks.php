<?php

namespace MediaWiki\Extension\TopoJson;

use MediaWiki\Config\Config;
use MediaWiki\Hook\ParserFirstCallInitHook;
use MediaWiki\Html\Html;
use MediaWiki\Json\FormatJson;
use Parser;
use PPFrame;

class Hooks implements ParserFirstCallInitHook {

	private const CACHE_EXPIRY = 3600;

	private const DEFAULT_LIMIT = 500;

	private Config $config;

	public function __construct( Config $mainConfig ) {
		$this->config = $mainConfig;
	}

	public function onParserFirstCallInit( $parser ) {
		$parser->setHook( 'topojson', [ $this, 'render' ] );
		$parser->setFunctionHook( 'topojson-names', [ $this, 'renderNames' ] );
		$parser->setFunctionHook( 'topojson-codes', [ $this, 'renderCodes' ] );
		$parser->setFunctionHook( 'topojson-unknown', [ $this, 'renderUnknown' ] );
	}

	/** <topojson map="…" property="…" limit="…">query</topojson> */
	public function render( $input, array $args, Parser $parser, PPFrame $frame ): string {
		$mapName = trim( $args['map'] ?? 'austria' );
		$map = $this->config->get( 'TopoJsonMaps' )[$mapName] ?? null;
		if ( $map === null ) {
			return $this->error( 'topojson-error-map', $mapName );
		}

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
			'attribution' => $map['attribution'] ?? '',
		];

		$html = Html::element( 'div', [
			'class' => 'ext-topojson',
			'data-topojson' => FormatJson::encode( $data ),
		] );

		if ( $result['truncated'] ) {
			$html .= $this->error( 'topojson-truncated', (string)$result['limit'] );
		}

		return $html;
	}

	/** {{#topojson-names:map}} */
	public function renderNames( Parser $parser, string $mapName = '' ) {
		$labels = $this->getLabels( $mapName );

		return is_array( $labels ) ? implode( ',', array_keys( $labels ) ) : $this->asHtml( $labels );
	}

	/** {{#topojson-codes:names|map}} */
	public function renderCodes( Parser $parser, string $names = '', string $mapName = '' ): string {
		$labels = $this->getLabels( $mapName );
		if ( !is_array( $labels ) ) {
			return '';
		}

		return implode( ',', Places::lookUp( $labels, $names )[0] );
	}

	/** {{#topojson-unknown:names|map}} */
	public function renderUnknown( Parser $parser, string $names = '', string $mapName = '' ) {
		$labels = $this->getLabels( $mapName );
		if ( !is_array( $labels ) ) {
			return $this->asHtml( $labels );
		}
		$unknown = Places::lookUp( $labels, $names )[1];
		if ( $unknown === [] ) {
			return '';
		}

		return $this->asHtml( $this->error( 'topojson-unknown-places', implode( ', ', $unknown ) ) );
	}

	/** @return array<string,string>|string Labels, or an error as HTML */
	private function getLabels( string $mapName ) {
		$mapName = trim( $mapName ) ?: 'austria';
		$map = $this->config->get( 'TopoJsonMaps' )[$mapName] ?? null;
		if ( $map === null ) {
			return $this->error( 'topojson-error-map', $mapName );
		}

		return Places::getLabels( $map ) ?? $this->error( 'topojson-error-places', $mapName );
	}

	private function asHtml( string $html ): array {
		return [ $html, 'noparse' => true, 'isHTML' => true ];
	}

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
