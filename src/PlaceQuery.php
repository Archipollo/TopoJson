<?php

namespace MediaWiki\Extension\TopoJson;

use SMW\StoreFactory;

class PlaceQuery {

	/** @return array{places: array<string,string[]>, truncated: bool, failed: bool, limit: int} */
	public function run( string $condition, string $property, int $limit ): array {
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
			// SMW may have lowered the requested limit
			'limit' => $query->getLimit(),
			'failed' => $places === [] && $query->getErrors() !== [],
		];
	}

	private function getCode( $value ): string {
		$item = $value->getDataItem();

		// Numbers are formatted for display (e.g. "10,101"), so use the raw value
		if ( method_exists( $item, 'getNumber' ) ) {
			return (string)$item->getNumber();
		}

		return trim( $value->getWikiValue() );
	}
}
