<?php

namespace alcamo\dom;

use alcamo\exception\{
    DataValidationFailed,
    FileLoadFailed,
    SyntaxError,
    Uninitialized
};
use alcamo\uri\FileUriFactory;
use PHPUnit\Framework\TestCase;

class DocumentTest extends TestCase
{
    public const DATA_DIR = __DIR__ . DIRECTORY_SEPARATOR;

    public function testClone(): void
    {
        $doc1 = Document::newFromPathname(self::DATA_DIR . 'foo.xml');

        $doc2 = clone $doc1;

        $this->assertSame($doc1->getXPath(), $doc1->getXPath());

        $this->assertFalse($doc1->getXPath() === $doc2->getXPath());

        $doc2->removeChild(
            $doc2->query('/processing-instruction("xml-stylesheet")')[0]
        );

        $this->assertNull($doc2->getXsltStylesheet());
    }

    public function testGetDocumentFactory(): void
    {
        $fooUri = (new FileUriFactory())->create(self::DATA_DIR . 'foo.xml');

        $fooDoc = Document::newFromPathname(
            self::DATA_DIR . 'foo.xml',
            null,
            4096,
            0
        );

        $documentFactory = $fooDoc->getDocumentFactory();

        $this->assertInstanceOf(DocumentFactory::class, $documentFactory);
        $this->assertEquals($fooUri, $documentFactory->getBaseUri());
        $this->assertSame(4096, $documentFactory->getLoadFlags());
        $this->assertSame(0, $documentFactory->getLibxmlOptions());

        $fooDoc2 = $documentFactory->createFromUri($fooUri, null, false);

        $firstChild = $fooDoc2->documentElement->firstChild;

        $this->assertInstanceOf(Text::class, $firstChild);
        $this->assertSame("\n  ", (string)$firstChild);
    }

    public function testGetIdentifierUri(): void
    {
        $fooUri = (new FileUriFactory())->create(self::DATA_DIR . 'foo.xml');

        $foo1 = Document::newFromUri($fooUri);

        $this->assertSame((string)$fooUri, $foo1->getIdentifierUri());

        $dir = getcwd();

        chdir(self::DATA_DIR);

        $foo2 = Document::newFromUri('foo.xml');

        chdir($dir);

        $this->assertNull($foo2->getIdentifierUri());

        $foo3 = Document::newFromXmlText(
            file_get_contents(self::DATA_DIR . 'foo.xml')
        );

        $this->assertSame(
            'tag:rv1971@web.de,2021:alcamo:hash:md5:f7f80c3d3e3bb190a5e0bce994afcf35',
            $foo3->getIdentifierUri()
        );
    }

    public function testGetConserve(): void
    {
        $fooUri = (new FileUriFactory())->create(self::DATA_DIR . 'foo.xml');

        $foo1 = Document::newFromUri($fooUri)->documentElement;

        $this->assertInstanceOf(\DOMDocument::class, $foo1->ownerDocument);
        $this->assertFalse($foo1 instanceof Document);

        $foo2 = Document::newFromUri($fooUri)->conserve()->documentElement;

        $this->assertInstanceOf(Document::class, $foo2->ownerDocument);

        $foo2->ownerDocument->unconserve();

        $this->assertInstanceOf(\DOMDocument::class, $foo2->ownerDocument);
        $this->assertFalse($foo2 instanceof Document);
    }

    public function testGetIterator(): void
    {
        /* This also tests class ChildElementsIterator. */

        $fooUri = (new FileUriFactory())->create(self::DATA_DIR . 'foo.xml');

        $fooDoc = Document::newFromUri($fooUri);

        $data = [];

        foreach ($fooDoc as $i => $element) {
            $data[$i] = $element->localName;
        }

        $this->assertSame([ 0 => 'bar' ], $data);
    }

    /**
     * @dataProvider arrayAccessProvider
     */
    public function testArrayAccess($key, $expectedLocalName): void
    {
        $fooUri = (new FileUriFactory())->create(self::DATA_DIR . 'foo.xml');

        $fooDoc = Document::newFromUri($fooUri);

        if (isset($expectedLocalName)) {
            $this->assertTrue(isset($fooDoc[$key]));
            $this->assertSame($expectedLocalName, $fooDoc[$key]->localName);
        } else {
            $this->assertFalse(isset($fooDoc[$key]));
            $this->assertNull($fooDoc[$key]);
        }
    }

    public function arrayAccessProvider(): array
    {
        return [
            [ 'bar', 'bar' ],
            [ 'baz', null ]
        ];
    }

    public function xPathTest(): void
    {
        $fooUri = (new FileUriFactory())->create(self::DATA_DIR . 'foo.xml');

        $fooDoc = Document::newFromUri($fooUri);

        $this->assertInstanceOf(
            ProcessingInstruction::class,
            $fooDoc->query('node()')[2]->nodeType
        );

        $this->assertSame(2, $fooDoc->evaluate('count("//comment()")'));
    }

    public function testGetXsltStylesheet(): void
    {
        $fooUri = (new FileUriFactory())->create(
            self::DATA_DIR . DIRECTORY_SEPARATOR
                . 'extended' . DIRECTORY_SEPARATOR . 'foo.xml'
        );

        $fooDoc = Document::newFromUri($fooUri);

        $xslt = $fooDoc->getXsltStylesheet();

        $this->assertSame($xslt, $fooDoc->getXsltStylesheet());

        $this->assertInstanceOf(Document::class, $xslt);

        $this->assertSame('stylesheet', $xslt->documentElement->localName);

        $barUri = (new FileUriFactory())->create(self::DATA_DIR . 'bar.xml');

        $barDoc = Document::newFromUri($barUri);

        $this->assertNull($barDoc->getXsltStylesheet());
    }

    public function testLoadUriException1(): void
    {
        $this->expectException(FileLoadFailed::class);
        $this->expectExceptionMessage(
            'Failed to load "none.xml"; DOMDocument::load(): I/O warning : '
                . 'failed to load'
        );

        Document::newFromUri('none.xml');
    }

    public function testLoadUriException2(): void
    {
        $illFormedUri =
            (new FileUriFactory())->create(self::DATA_DIR . 'ill-formed.xml');

        $this->expectException(FileLoadFailed::class);
        $this->expectExceptionMessage(
            "DOMDocument::load(): Start tag expected, '<' not found"
        );

        Document::newFromUri($illFormedUri);
    }

    public function testLoadXmlException(): void
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage(
            "DOMDocument::loadXML(): Start tag expected, '<' not found"
        );

        Document::newFromXmlText('ILL-FORMED');
    }

    public function testGetXPathException(): void
    {
        $doc = new Document();

        $this->expectException(Uninitialized::class);
        $this->expectExceptionMessage(
            'Attempt to access uninitialized object <alcamo\dom\Document>'
        );

        $doc->getXPath();
    }

    public function testGetXsltStylesheetException(): void
    {
        $doc = new Document();

        $this->expectException(Uninitialized::class);
        $this->expectExceptionMessage(
            'Attempt to access uninitialized object <alcamo\dom\Document>'
        );

        $doc->getXsltStylesheet();
    }

    public function testValidateDcIdentifier(): void
    {
        $doc1 = Document::newFromPathname(self::DATA_DIR . 'foo.xml');

        $this->assertSame(
            '',
            $doc1->documentElement
                ->getAttributeNS(Document::DC_NS, 'identifier')
        );

        /* No dc:identifier is OK. */
        $doc1->validateDcIdentifier();

        $doc2 = Document::newFromPathname(self::DATA_DIR . 'empty-baz.xml');

        $this->assertSame(
            'empty-baz',
            $doc2->documentElement
                ->getAttributeNS(Document::DC_NS, 'identifier')
        );

        /* Correct dc:identifier is OK. */
        $doc2->validateDcIdentifier();

        $doc3 = clone $doc2;

        $this->assertNull($doc3->getIdentifierUri());

        /* No identifier URI is OK. */
        $doc3->validateDcIdentifier();

        $doc4 = Document::newFromPathname(self::DATA_DIR . 'foo.xml');

        $doc4->documentElement
            ->setAttributeNS(Document::DC_NS, 'dc:identifier', 'foo:bar');

        $this->assertSame(
            'foo:bar',
            $doc4->documentElement
                ->getAttributeNS(Document::DC_NS, 'identifier')
        );

        /* dc:identifier containing colon is OK. */
        $doc4->validateDcIdentifier();

        $doc5 = Document::newFromXmlText(
            '<?xml version="1.0"?>'
                . '<qux xmlns:dc="http://purl.org/dc/terms/" '
                . 'dc:identifier="qux"/>'
        );

        /* Identifier URI with hash is OK. */
        $doc5->validateDcIdentifier();

        $doc6 = Document::newFromPathname(self::DATA_DIR . 'foo.xml');

        $doc6->documentElement
            ->setAttributeNS(Document::DC_NS, 'dc:identifier', 'bar');

        $this->expectException(DataValidationFailed::class);
        $this->expectExceptionMessage(
            'dc:identifier "bar" does not match document URI'
        );

        $doc6->validateDcIdentifier();
    }

    public function testValidateRdfsDatatypeUris(): void
    {
        $doc = Document::newFromPathname(self::DATA_DIR . 'rdf-type.xml');

        $this->expectException(DataValidationFailed::class);
        $this->expectExceptionMessage('Validation failed at line 9 at URI');

        $doc->validateRdfsDatatypeUris('/*/rdf:type');
    }
}
