<?php

declare( strict_types = 1 );

namespace WikibaseQuality\ConstraintReport\Tests;

use Wikibase\DataModel\Services\Lookup\PropertyDataTypeLookup;

/**
 * @license GPL-2.0-or-later
 */
trait PropertyDataTypeLookupMockingTrait {

	protected function mockPropertyDataTypeLookup() {
		$lookup = $this->createMock( PropertyDataTypeLookup::class );
		$lookup->method( 'getDataTypeIdForProperty' )
			->willReturn( 'any_value' );
		$this->setService( 'WikibaseRepo.PropertyDataTypeLookup', $lookup );
	}

}
