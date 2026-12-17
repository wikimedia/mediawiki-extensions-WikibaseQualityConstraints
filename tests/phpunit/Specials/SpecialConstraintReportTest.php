<?php

namespace WikibaseQuality\ConstraintReport\Tests\Specials;

use DataValues\StringValue;
use MediaWiki\Config\MultiConfig;
use MediaWiki\Exception\PermissionsError;
use MediaWiki\MediaWikiServices;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Tests\Specials\SpecialPageTestBase;
use Wikibase\DataModel\Entity\EntityId;
use Wikibase\DataModel\Entity\Item;
use Wikibase\DataModel\Entity\Property;
use Wikibase\DataModel\Services\Statement\GuidGenerator;
use Wikibase\DataModel\Snak\PropertyValueSnak;
use Wikibase\DataModel\Statement\Statement;
use Wikibase\Repo\WikibaseRepo;
use WikibaseQuality\ConstraintReport\ConstraintsServices;
use WikibaseQuality\ConstraintReport\Specials\SpecialConstraintReport;
use WikibaseQuality\ConstraintReport\Tests\DefaultConfig;
use Wikimedia\Stats\StatsFactory;

/**
 * @covers \WikibaseQuality\ConstraintReport\Specials\SpecialConstraintReport
 *
 * @group WikibaseQualityConstraints
 * @group Database
 * @group medium
 *
 * @author BP2014N1
 * @license GPL-2.0-or-later
 */
class SpecialConstraintReportTest extends SpecialPageTestBase {
	use DefaultConfig;

	/**
	 * Id of a item that (hopefully) does not exist.
	 */
	private const NOT_EXISTENT_ITEM_ID = 'Q2147483647';

	/**
	 * @var EntityId[]
	 */
	private static $idMap;

	protected function setUp(): void {
		parent::setUp();
		$config = new MultiConfig( [
			self::getDefaultConfig(),
			MediaWikiServices::getInstance()->getMainConfig(),
		] );
		$this->setService( 'MainConfig', $config );
	}

	protected function newSpecialPage() {
		return new SpecialConstraintReport(
			StatsFactory::newNull(),
			WikibaseRepo::getEntityIdHtmlLinkFormatterFactory(),
			WikibaseRepo::getEntityIdLabelFormatterFactory(),
			WikibaseRepo::getEntityIdParser(),
			WikibaseRepo::getEntityTitleLookup(),
			WikibaseRepo::getLanguageFallbackChainFactory(),
			WikibaseRepo::getEntityLookup(),
			ConstraintsServices::getDelegatingConstraintChecker(),
			ConstraintsServices::getViolationMessageRendererFactory(),
		);
	}

	public function addDBDataOnce() {
		$store = WikibaseRepo::getEntityStore();

		$editor = $this->getTestUser()->getUser();

		$propertyP1 = Property::newFromType( 'string' );
		$store->saveEntity( $propertyP1, 'TestEntityP1', $editor, EDIT_NEW );
		self::$idMap[ 'P1' ] = $propertyP1->getId();

		$itemQ1 = new Item();
		$store->saveEntity( $itemQ1, 'TestEntityQ1', $editor, EDIT_NEW );
		self::$idMap[ 'Q1' ] = $itemQ1->getId();

		$statementGuidGenerator = new GuidGenerator();

		$dataValue = new StringValue( 'foo' );
		$snak = new PropertyValueSnak( self::$idMap[ 'P1' ], $dataValue );
		$statement = new Statement( $snak );
		$statementGuid = $statementGuidGenerator->newGuid( self::$idMap[ 'Q1' ] );
		$statement->setGuid( $statementGuid );
		$itemQ1->getStatements()->addStatement( $statement );

		$store->saveEntity( $itemQ1, 'TestEntityQ1', $editor, EDIT_UPDATE );
	}

	public function addDBData() {
		$this->getDb()->newInsertQueryBuilder()
			->insertInto( 'wbqc_constraints' )
			->row( [
				'constraint_guid' => '1',
				'pid' => self::$idMap[ 'P1' ]->getNumericId(),
				'constraint_type_qid' =>
					self::getDefaultConfig()->get( 'WBQualityConstraintsMultiValueConstraintId' ),
				'constraint_parameters' => '{}',
			] )
			->row( [
				'constraint_guid' => '3',
				'pid' => self::$idMap[ 'P1' ]->getNumericId(),
				'constraint_type_qid' =>
					self::getDefaultConfig()->get( 'WBQualityConstraintsSingleValueConstraintId' ),
				'constraint_parameters' => '{}',
			] )
			->caller( __METHOD__ )
			->execute();
	}

	/**
	 * @dataProvider provideRequestsAndMatchers
	 */
	public function testExecute( $subPage, array $request, $userLanguage, array $matchers ) {
		$this->setGroupPermissions( '*', 'wbqc-check-constraints-uncached', true );
		$request = new FauxRequest( $request );

		if ( $subPage !== null ) {
			// the added item is Q1; this solves the problem that the provider is executed before the test
			$id = self::$idMap['Q1'];
			$subPage = str_replace( '$id', $id->getSerialization(), $subPage );
		}

		// assert matchers
		[ $output ] = $this->executeSpecialPage( $subPage, $request, $userLanguage );
		foreach ( $matchers as $key => $regex ) {
			$this->assertMatchesRegularExpression(
				$regex,
				$output,
				"Failed to assert output: $key"
			);
		}
	}

	public static function provideRequestsAndMatchers() {
		$userLanguage = 'qqx';
		$cases = [];
		$matchers = [];

		// Empty input
		$matchers['explanationOne'] = '/<p>\(wbqc-constraintreport-explanation-part-one\)<\/p>/';

		$matchers['explanationTwo'] = '/<p>\(wbqc-constraintreport-explanation-part-two\)<\/p>/';

		$matchers['entityId'] = "/<div [^>]+\bclass='[^']+wbqc-constraintreport-form-entity-id[^']+'[^>]+>.+" .
			"<input [^>]+\bname='entityid'[^>]+\bplaceholder='\(wbqc-constraintreport-form-entityid-placeholder\)'[^>]+>/";

		$matchers['submit'] = "/<button type='submit'[^>]+>.+<span[^>]+>\(wbqc-constraintreport-form-submit-label\)<\/span>/";

		$cases[ 'empty' ] = [ '', [], $userLanguage, $matchers ];

		// Invalid input
		$matchers['error'] = '/<p class="wbqc-constraintreport-notice wbqc-constraintreport-notice-error">' .
			'\(wbqc-constraintreport-invalid-entity-id\)<\/p>/';

		$cases[ 'invalid input 1' ] = [ 'Qwertz', [], $userLanguage, $matchers ];
		$cases[ 'invalid input 2' ] = [ '300', [], $userLanguage, $matchers ];
		$cases[ 'invalid input 3 (subpage)' ] = [ '_', [], $userLanguage, $matchers ];
		$cases[ 'invalid input 3 (POST)' ] = [ null, [ 'entityid' => '_' ], $userLanguage, $matchers ];

		// Valid input but entity does not exist
		unset( $matchers[ 'error' ] );

		$matchers['error'] = '/<p class="wbqc-constraintreport-notice wbqc-constraintreport-notice-error">' .
			'\(wbqc-constraintreport-not-existent-entity\)<\/p>/';

		$cases[ 'valid input - not existing item' ] = [
			self::NOT_EXISTENT_ITEM_ID,
			[],
			$userLanguage,
			$matchers,
		];

		// Valid input and entity exists
		unset( $matchers[ 'error' ] );

		$matchers['result for'] = '/<h3>\(wbqc-constraintreport-result-headline\)\(word-separator\)</';

		$matchers['result table'] = '/<table class="wikitable sortable">/';

		$matchers['column status'] =
			'/<th role="columnheader button">\(wbqc-constraintreport-result-table-header-status\)<\/th>/';

		$matchers['column property'] =
			'/<th role="columnheader button">\(wbqc-constraintreport-result-table-header-property\)<\/th>/';

		$matchers['column message'] =
			'/<th role="columnheader button">\(wbqc-constraintreport-result-table-header-message\)<\/th>/';

		$matchers['column constraint'] =
			'/<th role="columnheader button">\(wbqc-constraintreport-result-table-header-constraint\)<\/th>/';

		$matchers['value status - warning'] = '/<span class="wbqc-status wbqc-status-warning">.+' .
			'<label[^>]+>\(wbqc-constraintreport-status-warning\)<\/label>/';

		$matchers['value status - compliance'] = '/<span class="wbqc-status wbqc-status-compliance">' .
			'<label[^>]+>\(wbqc-constraintreport-status-compliance\)<\/label>/';

		$cases[ 'valid input - existing item' ] = [ '$id', [], $userLanguage, $matchers ];

		return $cases;
	}

	public function testExecuteAnonymous(): void {
		$this->setGroupPermissions( '*', 'wbqc-check-constraints-uncached', false );

		$this->expectException( PermissionsError::class );
		$this->executeSpecialPage();
	}

}
