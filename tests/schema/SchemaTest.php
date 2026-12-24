<?php

namespace alcamo\dom\schema;

use alcamo\dom\Document;
use alcamo\dom\schema\component\{
    AtomicType,
    AttrInterface,
    ComplexType,
    Element,
    EnumerationType,
    PredefinedAnySimpleType,
    TypeInterface,
    UnionType
};
use alcamo\exception\DataValidationFailed;
use alcamo\uri\{FileUriFactory, Uri};
use alcamo\xml\XName;
use GuzzleHttp\Psr7\UriResolver;
use PHPUnit\Framework\TestCase;

class SchemaTest extends TestCase
{
    public const FOO_NS = 'http://foo.example.org';

    private static $schema_;

    public static function setUpBeforeClass(): void
    {
        self::$schema_ = (new SchemaFactory())->createFromDocument(
            Document::newFromUri(
                (new FileUriFactory())
                    ->create(__DIR__ . DIRECTORY_SEPARATOR . 'foo.xml')
            )
        );
    }

    public function testAddXsds(): void
    {
        $schemaFactory = (new SchemaFactory());

        $schema = $schemaFactory->createFromUris(
            [
                (new FileUriFactory())
                    ->create(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'bar.xsd')
            ]
        );

        $this->assertSame(5, count($schema->getTopXsds()));

        $this->assertStringContainsString(
            'bar.xsd',
            array_keys($schema->getTopXsds())[2]
        );

        $schema->addUris(
            [
                (new FileUriFactory())
                    ->create(
                        dirname(__DIR__) . DIRECTORY_SEPARATOR . 'bar2.xsd'
                    )
            ]
        );

        $this->assertSame(5, count($schema->getTopXsds()));

        $this->assertStringContainsString(
            'foo.xsd',
            array_keys($schema->getTopXsds())[2]
        );

        $this->assertSame(
            'NMTOKEN',
            $schema->getGlobalType(self::FOO_NS . ' SimpleList')
                ->getItemType()->getXName()->getLocalName()
        );

        $schema->addUris(
            [
                (new FileUriFactory())
                    ->create(
                        dirname(__DIR__) . DIRECTORY_SEPARATOR . 'foo-wrong.xsd'
                    )
            ]
        );

        $this->assertSame(
            'NMTOKEN',
            $schema->getGlobalType(self::FOO_NS . ' SimpleList')
                ->getItemType()->getXName()->getLocalName()
        );
    }

    public function testGetAnyType(): void
    {
        $anySimpleType = self::$schema_->getAnySimpleType();

        $this->assertInstanceOf(PredefinedAnySimpleType::class, $anySimpleType);

        $anyType = self::$schema_->getAnyType();

        $this->assertSame($anySimpleType->getBaseType(), $anyType);

        $this->assertEquals(
            new XName(Schema::XSD_NS, 'anyType'),
            $anyType->getXName()
        );
    }

    /**
     * @dataProvider getGlobalAttrProvider
     */
    public function testGetGlobalAttr(
        $xNameString,
        $expectedTypeClass,
        $expectedTypeXName
    ): void {
        $attr = self::$schema_->getGlobalAttr($xNameString);

        $this->assertSame($attr, self::$schema_->getGlobalAttr($xNameString));

        $type = $attr->getType();

        $this->assertSame($type, $attr->getType());

        $this->assertInstanceOf($expectedTypeClass, $type);

        $this->assertSame($expectedTypeXName, (string)$type->getXName());
    }

    public function getGlobalAttrProvider(): array
    {
        return [
            [ Schema::XML_NS . ' lang', UnionType::class, '' ],
            [
                Schema::XML_NS . ' base',
                AtomicType::class,
                Schema::XSD_NS . ' anyURI'
            ]
        ];
    }

    /**
     * @dataProvider getGlobalAttrGroupProvider
     */
    public function testGetGlobalAttrGroup(
        $xNameString,
        $expectedAttrXNames
    ): void {
        $attrGroup = self::$schema_->getGlobalAttrGroup($xNameString);

        $this->assertSame(
            $attrGroup,
            self::$schema_->getGlobalAttrGroup($xNameString)
        );

        $this->assertSame(
            $expectedAttrXNames,
            array_keys($attrGroup->getAttrs())
        );
    }

    public function getGlobalAttrGroupProvider(): array
    {
        return [
            [ Schema::XSD_NS . ' occurs', [ 'minOccurs', 'maxOccurs' ] ],
            [ Schema::XSD_NS . ' defRef', [ 'name', 'ref' ] ]
        ];
    }

    /**
     * @dataProvider getGlobalElementProvider
     */
    public function testGetGlobalElement(
        $xNameString,
        $expectedTypeClass,
        $expectedTypeXName
    ): void {
        $element = self::$schema_->getGlobalElement($xNameString);

        $this->assertSame(
            $element,
            self::$schema_->getGlobalElement($xNameString)
        );

        $type = $element->getType();

        $this->assertSame($type, $element->getType());

        $this->assertInstanceOf($expectedTypeClass, $type);

        $this->assertSame($expectedTypeXName, (string)$type->getXName());
    }

    public function getGlobalElementProvider(): array
    {
        return [
            [ Schema::XSD_NS . ' schema', ComplexType::class, '' ],
            [
                Schema::XSD_NS . ' anyAttribute',
                ComplexType::class,
                Schema::XSD_NS . ' wildcard',
            ]
        ];
    }

    /**
     * @dataProvider getGlobalGroupProvider
     */
    public function testGetGlobalGroup(
        $xNameString,
        $expectedElementXNames
    ): void {
        $group = self::$schema_->getGlobalGroup($xNameString);

        $this->assertSame(
            $group,
            self::$schema_->getGlobalGroup($xNameString)
        );

        $this->assertSame(
            $expectedElementXNames,
            array_keys($group->getElements())
        );
    }

    public function getGlobalGroupProvider(): array
    {
        return [
            [
                Schema::XSD_NS . ' schemaTop',
                [
                    Schema::XSD_NS . ' simpleType',
                    Schema::XSD_NS . ' complexType',
                    Schema::XSD_NS . ' group',
                    Schema::XSD_NS . ' attributeGroup',
                    Schema::XSD_NS . ' element',
                    Schema::XSD_NS . ' attribute',
                    Schema::XSD_NS . ' notation'
                ]
            ]
        ];
    }

    /**
     * @dataProvider getGlobalNotationProvider
     */
    public function testGetGlobalNotation($xNameString, $expectedPublic): void
    {
        $this->assertSame(
            $expectedPublic,
            self::$schema_->getGlobalNotation($xNameString)->getXsdElement()
                ->public
        );
    }

    public function getGlobalNotationProvider(): array
    {
        return [
            [ 'http://foo.example.org jpeg', 'image/jpeg' ]
        ];
    }

    /**
     * @dataProvider getGlobalTypeProvider
     */
    public function testGetGlobalType($xNameString, $expectedTypeClass): void
    {
        $type = self::$schema_->getGlobalType($xNameString);

        $this->assertSame(
            $type,
            self::$schema_->getGlobalType($xNameString)
        );

        $this->assertInstanceOf($expectedTypeClass, $type);
    }

    public function getGlobalTypeProvider(): array
    {
        return [
            [ Schema::XSD_NS . ' allNNI', UnionType::class ],
            [ Schema::XSD_NS . ' attribute', ComplexType::class ]
        ];
    }

    public function testGetGlobalAttrs(): void
    {
        $globalAttrs = self::$schema_->getGlobalAttrs();

        $stats = [];

        foreach ($globalAttrs as $xNameString => $attr) {
            $this->assertInstanceOf(AttrInterface::class, $attr);

            $this->assertSame($xNameString, (string)$attr->getXName());

            $this->assertSame(
                $attr,
                self::$schema_->getGlobalAttr($xNameString)
            );

            $nsName = $attr->getXName()->getNsName();

            if (isset($stats[$nsName])) {
                $stats[$nsName]++;
            } else {
                $stats[$nsName] = 1;
            }
        }

        ksort($stats);

        $this->assertSame(
            [
                Schema::XSI_NS => 2,
                Schema::XML_NS => 4
            ],
            $stats
        );
    }

    public function testGetGlobalElements(): void
    {
        $globalElements = self::$schema_->getGlobalElements();

        $stats = [];

        foreach ($globalElements as $xNameString => $element) {
            $this->assertInstanceOf(Element::class, $element);

            $this->assertSame($xNameString, (string)$element->getXName());

            $this->assertSame(
                $element,
                self::$schema_->getGlobalElement($xNameString)
            );

            $nsName = $element->getXName()->getNsName();

            if (isset($stats[$nsName])) {
                $stats[$nsName]++;
            } else {
                $stats[$nsName] = 1;
            }
        }

        ksort($stats);

        $this->assertSame(
            [
                Schema::XSD_NS => 41,
                'https://bar.example.com' => 1
            ],
            $stats
        );
    }

    public function testGetGlobalTypes(): void
    {
        $globalTypes = self::$schema_->getGlobalTypes();

        $stats = [];

        foreach ($globalTypes as $xNameString => $type) {
            $this->assertInstanceOf(TypeInterface::class, $type);

            $this->assertSame($xNameString, (string)$type->getXName());

            $this->assertSame(
                $type,
                self::$schema_->getGlobalType($xNameString)
            );

            $nsName = $type->getXName()->getNsName();

            if (isset($stats[$nsName])) {
                $stats[$nsName]++;
            } else {
                $stats[$nsName] = 1;
            }
        }

        ksort($stats);

        $this->assertSame(
            [
                self::FOO_NS => 4,
                Schema::XH11D_NS => 40,
                Schema::XSD_NS => 92
            ],
            $stats
        );
    }

    /**
     * @dataProvider lookupElementTypeProvider
     */
    public function testLookupElementType($id, $expectedTypeLineNo): void
    {
        $fileUriFactory = new FileUriFactory();

        $schema = (new SchemaFactory())->createFromUris(
            [
                $fileUriFactory
                    ->create(__DIR__ . DIRECTORY_SEPARATOR . 'bar.xsd')
            ]
        );

        $doc = $schema->getDocumentFactory()->createFromUri(
            $fileUriFactory->create(__DIR__ . DIRECTORY_SEPARATOR . 'bar.xml')
        );

        $element = $doc[$id];

        if (isset($expectedTypeLineNo)) {
            $this->assertSame(
                $expectedTypeLineNo,
                $schema->lookupElementType($element)->getXsdElement()
                    ->getLineNo()
            );
        } else {
            $this->assertSame(
                $schema->getAnyType(),
                $schema->lookupElementType($element)
            );
        }
    }

    public function lookupElementTypeProvider(): array
    {
        return [
            [ 'bar', 18 ],
            [ 'annotation', 1286 ],
            [ 'appinfo', 1259 ],
            [ 'corge', null ],
            [ 'empty', 35 ],
            [ 'qux', 68 ],
            [ 'quux', 43 ]
        ];
    }

    /**
     * @dataProvider createTypeFromUriProvider
     */
    public function testCreateTypeFromUri(
        $uri,
        $expectedClass,
        $expectedNsName
    ): void {
        $baseUri = (new FileUriFactory())
            ->create(__DIR__ . DIRECTORY_SEPARATOR);

        $uri = UriResolver::resolve($baseUri, new Uri($uri));

        $type = self::$schema_->createTypeFromUri($uri);

        $this->assertInstanceOf($expectedClass, $type);

        $this->assertSame($expectedNsName, $type->getXName()->getNsName());

        $this->assertSame($type, self::$schema_->createTypeFromUri($uri));
    }

    public function createTypeFromUriProvider(): array
    {
        return [
            [
                '../../xsd/XMLSchema.xsd#formChoice',
                EnumerationType::class,
                'http://www.w3.org/2001/XMLSchema'
            ],
            [
                '../../xsd/XMLSchema.xsd#derivationSet',
                UnionType::class,
                'http://www.w3.org/2001/XMLSchema'
            ],
            [
                'http://www.w3.org/2001/XMLSchema#boolean',
                AtomicType::class,
                'http://www.w3.org/2001/XMLSchema'
            ],
            [
                '../foo.xsd#UpperString',
                AtomicType::class,
                self::FOO_NS
            ],
            [
                "data:,%3C%3Fxml%20version='1.0'%3F%3E%3Cschema%20"
                    . "xmlns='http://www.w3.org/2001/XMLSchema'%20"
                    . "targetNamespace='tag:rv1971%40web.de,2021:alcamo:ns:base%23'%3E"
                    . "%3CsimpleType%20name='NumericString'%20"
                    . "xml:id='NumericString'%3E%3Crestriction%20"
                    . "base='string'%3E%3Cpattern%20value='%5Cd+'/%3E"
                    . "%3C/restriction%3E%3C/simpleType%3E%3C/schema%3E"
                    . "#NumericString",
                AtomicType::class,
                'tag:rv1971@web.de,2021:alcamo:ns:base#'
            ]
        ];
    }

    /**
     * @dataProvider createElementFromUriProvider
     */
    public function testCreateElementFromUri(
        $uri,
        $expectedNsName
    ): void {
        $baseUri = (new FileUriFactory())
            ->create(__DIR__ . DIRECTORY_SEPARATOR);

        $uri = UriResolver::resolve($baseUri, new Uri($uri));

        $element = self::$schema_->createElementFromUri($uri);

        $this->assertSame($expectedNsName, $element->getXName()->getNsName());

        $this->assertSame(
            $uri->getFragment(),
            $element->getXName()->getLocalName()
        );

        $this->assertSame($element, self::$schema_->createElementFromUri($uri));
    }

    public function createElementFromUriProvider(): array
    {
        return [
            [
                '../../xsd/XMLSchema.xsd#pattern',
                'http://www.w3.org/2001/XMLSchema'
            ]
        ];
    }

    public function testValidateRdfsDatatypeUri()
    {
        self::$schema_->validateRdfsDatatypeUri(
            'http://www.w3.org/1999/02/22-rdf-syntax-ns#langString'
        );

        self::$schema_->validateRdfsDatatypeUri(
            'http://www.w3.org/1999/02/22-rdf-syntax-ns#HTML'
        );

        self::$schema_->validateRdfsDatatypeUri(
            'http://www.w3.org/1999/02/22-rdf-syntax-ns#XMLLiteral'
        );

        self::$schema_->validateRdfsDatatypeUri(
            'http://www.w3.org/2001/XMLSchema#decimal'
        );

        self::$schema_->validateRdfsDatatypeUri(
            (new FileUriFactory())->create(
                __DIR__ . DIRECTORY_SEPARATOR . 'qux.1.xsd',
                'ListOfEnum'
            )
        );

        self::$schema_->validateRdfsDatatypeUri(
            (new FileUriFactory())->create(
                __DIR__ . DIRECTORY_SEPARATOR . 'qux.2.xsd',
                'SafeCurie'
            )
        );

        $this->expectException(DataValidationFailed::class);
        $this->expectExceptionMessage(
            'Validation failed; Return value of '
                . 'alcamo\dom\schema\Schema::createTypeFromXsdElement() '
                . 'must implement interface '
                . 'alcamo\dom\schema\component\TypeInterface'
        );

        self::$schema_->validateRdfsDatatypeUri(
            (new FileUriFactory())->create(
                __DIR__ . DIRECTORY_SEPARATOR . 'bar.xsd',
                'bar'
            )
        );
    }
}
