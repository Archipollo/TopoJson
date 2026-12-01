<?php

namespace MediaWiki\Extension\TopoJson;

use SMW\StoreFactory;

/**
 * Find out which places have pages matching a Semantic MediaWiki query.
 *
 * This is the only class that depends on Semantic MediaWiki.
 */
class PlaceQuery {

	/**
	 * @param string $condition SMW query condition, e.g. [[Category:Initiative]]
	 * @param string $property Property (or property chain) holding the place code
	 * @param int $limit Maximum number of pages
	 *
	 * @return array{places: array<string,string[]>, truncated: bool, failed: bool}
	 *   "places" maps each place code to the names of the matching pages
	 */
	public function run( string $condition, string $property, int $limit ): array {
		// Older SMW versions only know the global class name
		$processor = class_exists( '\SMW\Query\QueryProcessor' )
			? '\SMW\Query\QueryProcessor'
			: '\SMWQueryProcessor';

		[ $query ] = $processor::getQueryAndParamsFromFunctionParams(
			[ $condition, '?' . $property, 'limit=' . $limit, 'mainlabel=-' ],
			SMW_OUTPUT_WIKI,
			$processor::INLINE_QUERY,
			false
		);
		$result = StoreFactory::getStore()->getQueryResult( $query );

		$places = [];
		while ( ( $row = $result->getNext() ) !== false ) {
			foreach ( $row as $field ) {
				$title = $field->getResultSubject()->getTitle();
				if ( $title === null ) {
					continue;
				}
				$page = $title->getPrefixedText();

				while ( ( $value = $field->getNextDataValue() ) !== false ) {
					$code = $this->getCode( $value );
					if ( $code !== '' ) {
						// keyed by page name, as subobjects can repeat a page
						$places[$code][$page] = $page;
					}
				}
			}
		}

		foreach ( $places as $code => $pages ) {
			natcasesort( $pages );
			$places[$code] = array_values( $pages );
		}

		return [
			'places' => $places,
			'truncated' => $result->hasFurtherResults(),
			'failed' => $places === [] && $query->getErrors() !== [],
		];
	}

	/**
	 * @param \SMWDataValue $value
	 *
	 * @return string
	 */
	private function getCode( $value ): string {
		$item = $value->getDataItem();

		// Numbers are formatted for display (e.g. "10,101"), so use the raw value
		if ( method_exists( $item, 'getNumber' ) ) {
			return (string)$item->getNumber();
		}

		return trim( $value->getWikiValue() );
	}
}
