<?php

namespace MediaWiki\Extension\TopoJson;

class Places {

	/** @var array<string,array<string,string>|null> */
	private static array $cache = [];

	/** @return array<string,string>|null Code of each label */
	public static function getLabels( array $map ): ?array {
		$key = serialize( $map );
		if ( !array_key_exists( $key, self::$cache ) ) {
			self::$cache[$key] = self::readLabels( $map );
		}

		return self::$cache[$key];
	}

	/** @return array{0:string[],1:string[]} Known codes and unknown labels */
	public static function lookUp( array $labels, string $list ): array {
		$codes = [];
		$unknown = [];
		foreach ( explode( ',', $list ) as $label ) {
			$label = trim( $label );
			if ( $label === '' ) {
				continue;
			}
			if ( isset( $labels[$label] ) ) {
				$codes[$label] = $labels[$label];
			} else {
				$unknown[$label] = $label;
			}
		}

		return [ array_values( $codes ), array_values( $unknown ) ];
	}

	/** Places sharing a name get their region appended */
	public static function makeLabels( array $names, array $regions ): array {
		$nameCount = array_count_values( $names );

		$candidates = [];
		foreach ( $names as $code => $name ) {
			$region = self::getRegion( (string)$code, $regions );
			$candidates[$code] = $nameCount[$name] > 1 && $region !== null
				? "$name ($region)"
				: $name;
		}

		$labelCount = array_count_values( $candidates );
		$labels = [];
		foreach ( $candidates as $code => $label ) {
			// no commas, they separate the labels in lists
			if ( $labelCount[$label] > 1 ) {
				$region = self::getRegion( (string)$code, $regions );
				$label = $names[$code] . ' (' . ( $region === null ? '' : "$region " ) . $code . ')';
			}
			$labels[$label] = (string)$code;
		}
		uksort( $labels, 'strnatcasecmp' );

		return $labels;
	}

	private static function getRegion( string $code, array $regions ): ?string {
		foreach ( $regions as $prefix => $region ) {
			if ( str_starts_with( $code, (string)$prefix ) ) {
				return $region;
			}
		}

		return null;
	}

	private static function readLabels( array $map ): ?array {
		$file = $map['placesFile'];
		if ( preg_match( '!^(https?:)?/!', $file ) ) {
			return null;
		}
		$path = dirname( __DIR__ ) . '/json/' . $file;
		if ( !is_readable( $path ) ) {
			return null;
		}
		$topology = json_decode( file_get_contents( $path ), true );
		$geometries = $topology['objects'][$map['placesObject']]['geometries'] ?? null;
		if ( $geometries === null ) {
			return null;
		}

		$names = [];
		foreach ( $geometries as $geometry ) {
			$code = $geometry['properties'][$map['idKey']] ?? null;
			$name = $geometry['properties'][$map['nameKey']] ?? null;
			if ( $code !== null && $name !== null ) {
				$names[$code] = $name;
			}
		}

		return self::makeLabels( $names, $map['regions'] ?? [] );
	}
}
