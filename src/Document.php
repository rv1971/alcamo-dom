<?php

namespace alcamo\dom;

use alcamo\collection\PreventWriteArrayAccessTrait;
use alcamo\dom\schema\Schema;
use alcamo\exception\{
    DataValidationFailed,
    ErrorHandler,
    ExceptionInterface,
    FileLoadFailed,
    SyntaxError,
    Uninitialized
};
use alcamo\rdf_literal\LiteralFactory;
use alcamo\rdfa\RdfaFactory;
use alcamo\uri\{DataHashUriFactory, FileUriFactory, Uri, UriNormalizer};
use alcamo\xml\{NamespaceConstantsInterface, NamespaceMapsInterface};
use Psr\Http\Message\UriInterface;

/**
 * @namespace alcamo::dom
 *
 * @brief Convenience features for DOM nodes
 *
 * The derived classes for attribute and element nodes defined in
 * this namespace do not add properties, only methods, hence no special
 * measures are necessary to conserve nodes.
 */

/**
 * @brief DOM Document class with additional interfaces and features
 *
 * The ArrayAccess interface provides read access to elements by ID.
 *
 * The IteratorAggregate interface provides iteration over child elements of
 * the document element.
 *
 * @date Last reviewed 2025-10-26
 */
class Document extends \DOMDocument implements
    \ArrayAccess,
    HavingBaseUriInterface,
    HavingDocumentFactoryInterface,
    \IteratorAggregate,
    NamespaceConstantsInterface,
    XPathQueryableInterface
{
    use HavingBaseUriTrait;
    use HavingDocumentFactoryTrait;
    use PreventWriteArrayAccessTrait;

    /// Map of canonical namespace prefixes
    public const NS_PRFIX_TO_NS_NAME =
        NamespaceMapsInterface::NS_PRFIX_TO_NS_NAME;

    public const NS_NAME_TO_NS_PREFIX =
        NamespaceMapsInterface::NS_NAME_TO_NS_PREFIX;

    /// Default class for a new document factory
    public const DEFAULT_DOCUMENT_FACTORY_CLASS = DocumentFactory::class;

    /// Node classes that will be registered for each document instance
    public const NODE_CLASSES = [
        'DOMAttr'                  => Attr::class,
        'DOMComment'               => Comment::class,
        'DOMElement'               => Element::class,
        'DOMProcessingInstruction' => ProcessingInstruction::class,
        'DOMText'                  => Text::class
    ];

    /// Namespace for extensions to XML Schema
    public const SCHEMA_EXTENSION_NS = self::ALCAMO_SCHEMA_NS;

    /**
     * @brief Default libxml options when loading a document
     *
     * The option `LIBXML_PEDANTIC` has been removed because it makes the
     * parser fail when reading `xml:lang` values containing private
     * subtags. This is a known but unresolved bug in the underlying libxml2,
     * see [xmllint fails to validate
     * xs:language](https://stackoverflow.com/questions/29314958/xmllint-fails-to-validate-xslanguage).
     */
    public const LIBXML_OPTIONS = LIBXML_COMPACT | LIBXML_NOBLANKS;

    /// Validate document just after load (before xinclude(), if requested)
    public const VALIDATE_AFTER_LOAD = 1;

    /// Call xinclude() after load (and after validation, if requested)
    public const XINCLUDE_AFTER_LOAD = 2;

    /// Validate document after xinclude()
    public const VALIDATE_AFTER_XINCLUDE = 4;

    /**
     * @brief Validate that each shorthand pointer used in an XInclude refers
     * to an existing ID
     *
     * xinclude() does not complain when an \<include> element refers to an
     * existing document with a non-existing shorthand pointer, in other
     * words, when attempting to include an element in the referenced document
     * by its ID, but eh document contains no such ID.
     *
     * When the present constant is specified in the load flags, the
     * afterLoad() method checks for all \<include> elements having a
     * shorthand pointer that the referenced ID exists, provided that the
     * referecned document exists. It is not considered an error if the
     * document does not exist because this case is handled by the underlying
     * library (which considers this an error unless a fallback is defined).
     *
     * This validation may be expensive.
     */
    public const VALIDATE_XINCLUDE_SHORTHAND_POINTER = 8;

    /**
     * @brief Pretty-format and re-parse the document
     *
     * This is useful to get reasonable line numbers after xinclude() because
     * otherwise the included nodes keep their line numbers.
     */
    public const FORMAT_AND_REPARSE = 8;

    /// OR-Combination of the above constants
    public const LOAD_FLAGS = 0;

    /// Factory class used to create RDF literal objects
    public const LITERAL_FACTORY_CLASS = LiteralFactory::class;

    /// Factory class used to create RDFa data
    public const RDFA_FACTORY_CLASS = RdfaFactory::class;

    protected const SHORTHAND_POINTER_XINCLUDES_XPATH =
        '//xi:include[@xpointer][not(contains(@xpointer, "("))]';

    /**
     * @brief Create a document from a URI
     *
     * @param $uri URI to get the data from.
     *
     * @param $documentFactory Document factory to use to create dependent
     * documents, e.g. from links. If not specified, the Document factory will
     * be created by createDocumentFactory() when needed.
     *
     * @param $loadFlags OR-Combination of the above load constants
     *
     * @param $libxmlOptions See $options in
     * [DOMDocument::load()](https://www.php.net/manual/en/domdocument.load)
     *
     * @param $schemaLocationsMap Map of namespace names to schema locations
     * to add to xsi:schemaLocation. Items replace existing items with the
     * same namespace name.
     */
    public static function newFromUri(
        $uri,
        ?DocumentFactoryInterface $documentFactory = null,
        ?int $loadFlags = null,
        ?int $libxmlOptions = null,
        ?iterable $schemaLocationsMap = null
    ): self {
        $doc = new static($documentFactory, $loadFlags, $libxmlOptions, $uri);

        $doc->loadUri($uri, $schemaLocationsMap);

        return $doc;
    }

    /**
     * @brief Create a document from a local pathname
     *
     * @param $pathname complete path name in the local file system
     *
     * @param $documentFactory Document factory to use to create dependent
     * documents, e.g. from links. If not specified, the Document factory will
     * be created by createDocumentFactory() when needed.
     *
     * @param $loadFlags OR-Combination of the above load constants
     *
     * @param $libxmlOptions See $options in
     * [DOMDocument::load()](https://www.php.net/manual/en/domdocument.load)
     *
     * @param $schemaLocationsMap Map of namespace names to schema locations
     * to add to xsi:schemaLocation. Items replace existing items with the
     * same namespace name.
     */
    public static function newFromPathname(
        string $pathname,
        ?DocumentFactoryInterface $documentFactory = null,
        ?int $loadFlags = null,
        ?int $libxmlOptions = null,
        ?iterable $schemaLocationsMap = null
    ): self {
        return static::newFromUri(
            (new FileUriFactory())->create($pathname),
            $documentFactory,
            $loadFlags,
            $libxmlOptions,
            $schemaLocationsMap
        );
    }

    /**
     * @brief Create a document from XML text
     *
     * @param $xmlText XML text
     *
     * @param $documentFactory Document factory to use to create dependent
     * documents, e.g. from links. If not specified, the Document factory will
     * be created by createDocumentFactory() when needed.
     *
     * @param $loadFlags OR-Combination of the above load constants
     *
     * @param $libxmlOptions See $options in
     * [DOMDocument::load()](https://www.php.net/manual/en/domdocument.load)
     *
     * @param $uri Document URI
     *
     * @param $schemaLocationsMap Map of namespace names to schema locations
     * to add to xsi:schemaLocation. Items replace existing items with the
     * same namespace name.
     */
    public static function newFromXmlText(
        string $xmlText,
        ?DocumentFactoryInterface $documentFactory = null,
        ?int $loadFlags = null,
        ?int $libxmlOptions = null,
        $uri = null,
        ?iterable $schemaLocationsMap = null
    ) {
        $doc = new static($documentFactory, $loadFlags, $libxmlOptions, $uri);

        $doc->loadXmlText($xmlText, $uri, $schemaLocationsMap);

        return $doc;
    }

    private static $docRegistry_ = [];   ///< Used for conserve()

    protected $loadFlags_;               ///< int
    protected $libxmlOptions_;           ///< int

    private $identifierUri_;             ///< ?string
    private $xPath_;                     ///< XPath
    private $xsltStylesheetUri_ = false; ///< Uri or `null`
    private $xsltStylesheet_ = false;    ///< Document or `null`

    /// Call clearCache()
    public function __clone()
    {
        $this->clearCache();
        $this->identifierUri_ = null;
    }

    /**
     * @brief Construct an empty document
     *
     * @param $documentFactory Document factory to use to create dependent
     * documents, e.g. from links. If not specified, the document factory will
     * be created as an instance of DEFAULT_DOCUMENT_FACTORY_CLASS.
     *
     * @param $loadFlags OR-Combination of the above load constants
     *
     * @param $libxmlOptions See $options in
     * [DOMDocument::load()](https://www.php.net/manual/en/domdocument.load)
     *
     * @param $version The version number of the document as part of the XML
     * declaration.
     *
     * @param $encoding The encoding of the document as part of the XML
     * declaration.
     */
    public function __construct(
        ?DocumentFactoryInterface $documentFactory = null,
        ?int $loadFlags = null,
        ?int $libxmlOptions = null,
        $uri = null,
        $version = null,
        $encoding = null
    ) {
        parent::__construct($version, $encoding);

        $this->loadFlags_ = $loadFlags ?? static::LOAD_FLAGS;

        $this->libxmlOptions_ = $libxmlOptions ?? static::LIBXML_OPTIONS;

        if (isset($documentFactory)) {
            $this->documentFactory_ = $documentFactory;
        } else {
            $class = static::DEFAULT_DOCUMENT_FACTORY_CLASS;

            $this->documentFactory_ = new $class(
                $uri,
                $this->loadFlags_,
                $this->libxmlOptions_
            );
        }

        foreach (static::NODE_CLASSES as $baseClass => $extendedClass) {
            $this->registerNodeClass($baseClass, $extendedClass);
        }
    }

    public function getLibxmlOptions(): int
    {
        return $this->libxmlOptions_;
    }

    /**
     * @brief URI uniquely identifying the document, if available
     *
     * @return
     * - A tag URI containing a hash of the document content, if the document
     *   was created with newFromXmlText().
     * - Else, a normalized documentURI if the latter is absolute.
     * - Else `null`.
     */
    public function getIdentifierUri(): ?string
    {
        return $this->identifierUri_;
    }

    /// Get the main schema from the document factory's schema factory
    public function getSchema(): Schema
    {
        return $this->getDocumentFactory()->getSchemaFactory()->getMainSchema();
    }

    /**
     * @brief Load a URI into this document
     *
     * @param $uri URI to get the data from
     *
     * @param $schemaLocationsMap Map of namespace names to schema locations
     * to add to xsi:schemaLocation. Items replace existing items with the
     * same namespace name.
     *
     * @param $schemaLocationsMap Map of namespace names to schema locations
     * to add to xsi:schemaLocation. Items replace existing items with the
     * same namespace name.
     */
    public function loadUri($uri, ?iterable $schemaLocationsMap = null): void
    {
        $handler = new ErrorHandler();

        try {
            libxml_use_internal_errors(false);

            /* Remove file:// prefix because not all implementations support
             * it. */
            $this->load(
                substr($uri, 0, 7) == 'file://'
                    ? substr($uri, 7)
                    : $uri,
                $this->libxmlOptions_
            );
        } catch (\ErrorException $e) {
            /** @throw alcamo::exception::FileLoadFailed if any libxml warning
             *  or error occurs. */
            throw FileLoadFailed::newFromPrevious($e, [ 'filename' => $uri ]);
        }

        if (!($uri instanceof UriInterface)) {
            $uri = new Uri($uri);
        }

        if (Uri::isAbsolute($uri)) {
            $this->identifierUri_ =  (string)UriNormalizer::normalize($uri);
        }

        if (isset($schemaLocationsMap)) {
            $this->addSchemaLocations($schemaLocationsMap);
        }

        /** After loading, run the afterLoad() hook. */
        $this->afterLoad();
    }

    /**
     * @brief Load XML text into this document
     *
     * @param $xmlText XML text
     *
     * @param $uri Document URI
     */
    public function loadXmlText(
        string $xmlText,
        $uri = null,
        ?iterable $schemaLocationsMap = null
    ): void {
        $handler = new ErrorHandler();

        try {
            libxml_use_internal_errors(false);

            $this->loadXML($xmlText, $this->libxmlOptions_);
        } catch (\ErrorException $e) {
            /** @throw alcamo::exception::SyntaxError if any libxml warning or
             *  error occurs. */
            throw SyntaxError::newFromPrevious($e, [ 'inData' => $xmlText ]);
        }

        if (isset($uri)) {
            $this->documentURI = $uri;
        }

        $this->identifierUri_ = (new DataHashUriFactory())->create($xmlText);

        if (isset($schemaLocationsMap)) {
            $this->addSchemaLocations($schemaLocationsMap);
        }

        /** After loading, run the afterLoad() hook. */
        $this->afterLoad();
    }

    /**
     * @brief Ensure there is always a reference to the complete object
     *
     * Thus, it remains available through the `$ownerDocument` property of its
     * nodes. Without this, when no PHP variable references the document
     * object, the `$ownerDocument` property returns the bare DOMDocument
     * object, forgetting any properties added in this class and derived
     * classes.
     */
    public function conserve(): self
    {
        return (self::$docRegistry_[spl_object_hash($this)] = $this);
    }

    /// Undo the effect of conserve(), allowing the object to be destroyed
    public function unconserve(): void
    {
        unset(self::$docRegistry_[spl_object_hash($this)]);
    }

    /// Call alcamo::dom::Element::getIterator() on the document element
    public function getIterator(): \Traversable
    {
        return $this->documentElement->getIterator();
    }

    /// Provide readonly ArrayAccess access to elements by ID
    public function offsetExists($id): bool
    {
        return $this->getElementById($id) !== null;
    }

    /// Provide readonly ArrayAccess access to elements by ID
    public function offsetGet($id): ?Element
    {
        return $this->getElementById($id);
    }

    /// Get an XPath object cached in this document
    public function getXPath(): XPath
    {
        if (!isset($this->xPath_)) {
            if (!isset($this->documentElement)) {
                /** @throw alcamo::exception::Uninitialized if called on an
                 *  empty document. */
                throw new Uninitialized();
            }

            $this->xPath_ = new XPath($this);
        }

        return $this->xPath_;
    }

    /// Run DOMXPath::query() relative to the document's root node
    public function query(string $expr)
    {
        return $this->getXPath()->query($expr, $this);
    }

    /// Run DOMXPath::evaluate() relative the document's root node
    public function evaluate(string $expr)
    {
        return $this->getXPath()->evaluate($expr, $this);
    }

    /**
     * @brief Get an XSLT stylesheet URI based on the first xml-stylesheet
     * processing instruction, if any
     */
    public function getXsltStylesheetUri(): ?UriInterface
    {
        if ($this->xsltStylesheetUri_ === false) {
            if (!isset($this->documentElement)) {
                /** @throw alcamo::exception::Uninitialized if called on an
                 *  empty document. */
                throw new Uninitialized();
            }

            $pi = $this->query('processing-instruction("xml-stylesheet")')[0];

            if (!isset($pi) || $pi->type != 'text/xsl') {
                return $this->xsltStylesheetUri_ = null;
            }

            $this->xsltStylesheetUri_ = $pi->resolveUri($pi->href);
        }

        return $this->xsltStylesheetUri_;
    }

    /**
     * @brief Get an XSLT stylesheet based on the first xml-stylesheet
     * processing instruction, if any
     */
    public function getXsltStylesheet(): ?self
    {
        if ($this->xsltStylesheet_ === false) {
            $xsltStylesheetUri = $this->getXsltStylesheetUri();

            $this->xsltStylesheet_ = isset($xsltStylesheetUri)
                ? $this->documentFactory_->createFromUri($xsltStylesheetUri)
                : null;
        }

        return $this->xsltStylesheet_;
    }

    /// Factory used to create RDF literal objects
    public function getLiteralFactory(): LiteralFactory
    {
        $class = static::LITERAL_FACTORY_CLASS;

        return new $class();
    }

    /// Factory used to create RDFa data
    public function getRdfaFactory(): RdfaFactory
    {
        $class = static::RDFA_FACTORY_CLASS;

        return new $class();
    }

    /**
     * @brief Unset any properties that might refer to a preceding document
     * content.
     *
     * @note Derived classes that add properties may need to extend this
     * method.
     */
    public function clearCache(): void
    {
        $this->xPath_ = null;
        $this->xsltStylesheet_ = false;
    }

    /**
     * @brief Check if dc:identifier corresponds to the file URI
     *
     * Check whether the attribute `dc:identifier` of the document element, if
     * set, is equal to the basename in the identifier URI without suffix. The
     * check is skipped if
     * - there is no `dc:identifier` attribute, because it is the document
     *   schema's task to rule whether such an attribute is required;
     * - there is no identifier URI;
     * - `dc:identifier` contains a colon, which is considered an indicator
     *   that a different identifier system is used;
     * - the document URI has been created by alcamo::uri::DataHashUriFactory,
     *   in which case it contains a hash rather than a file name.
     */
    public function validateDcIdentifier(): void
    {
        $dcIdentifier =
            $this->documentElement->getAttributeNS(self::DC_NS, 'identifier');

        if ($dcIdentifier != '' && strpos($dcIdentifier, ':') === false) {
            $identifierUri = $this->getIdentifierUri();

            if (
                isset($identifierUri)
                    && substr(
                        $identifierUri,
                        0,
                        strlen(DataHashUriFactory::URI_PREFIX)
                    ) != DataHashUriFactory::URI_PREFIX
            ) {
                $identifier = pathinfo(
                    (new Uri($identifierUri))->getPath(),
                    PATHINFO_FILENAME
                );

                if ($dcIdentifier != $identifier) {
                    throw (new DataValidationFailed())->setMessageContext(
                        [
                            'atUri' => $this->getBaseUri(),
                            'inData' => 'dc:identifier',
                            'atLine' => $this->documentElement->getLineNo(),
                            'extraMessage' =>
                                'dc:identifier "' . $dcIdentifier
                                . '" does not match document URI "'
                                . $identifierUri . '"'
                        ]
                    );
                }
            }
        }
    }

    /**
     * @brief Check whether the node values found via $xPath denote
     * Rdfs:Datatype resources
     *
     * @throw if any such node value is neither the URI of a non-XML-Schema
     * predefined RDF datatype nor resolves to a simple XML Schema type.
     */
    public function validateRdfsDatatypeUris(string $xPath): void
    {
        $schema = $this->getSchema();

        foreach ($this->query($xPath) as $node) {
            $uri = $node->resolveUri($node->getValue());

            try {
                $schema->validateRdfsDatatypeUri($uri);
            } catch (ExceptionInterface $e) {
                $e->addMessageContext(
                    [
                        'atUri' => $this->documentURI,
                        'atLine' => $node->getLineNo()
                    ]
                );

                throw $e;
            }
        }
    }

    /**
     * @brief Apply load flags as in afterLoad()
     *
     * @param $loadFlags OR-Combination of the above load constants
     *
     * This allows, among others, to look into for XInclude elements before
     * expanding them, or to manipulate a document before validating it.
     */
    public function applyLoadFlags(int $loadFlags): void
    {
        if ($loadFlags & self::VALIDATE_AFTER_LOAD) {
            (new DocumentValidator())->validate($this);
        }

        if ($loadFlags & self::VALIDATE_XINCLUDE_SHORTHAND_POINTER) {
            foreach (
                $this->query(
                    static::SHORTHAND_POINTER_XINCLUDES_XPATH
                ) as $xinclude
            ) {
                if ($xinclude->hasAttribute('href')) {
                    /* It is not an error if the referenced document does not
                     * exist, or any error occurs when attempting to read
                     * it. The latter is relevant, for instance, when
                     * realpath() is applied to the URI of a document which is
                     * meant to optional. */
                    try {
                        $doc = $this->documentFactory_->createFromUri(
                            $xinclude->resolveUri($xinclude->getAttribute('href'))
                        );
                    } catch (\Exception $e) {
                        continue;
                    }

                    if (!isset($doc)) {
                        continue;
                    }
                } else {
                    $doc = $this;
                }

                if (
                    !$doc->getElementById($xinclude->getAttribute('xpointer'))
                ) {
                    $xpointer = $xinclude->getAttribute('xpointer');

                    /** @throw With VALIDATE_XINCLUDE_SHORTHAND_POINTER, throw
                     *  alcamo::exception::DataValidationFailed if a document
                     *  referenced in an \<include> exists but the referenced
                     *  ID does not. This also applies to \<include>s without
                     *  href attribute, which reference the present document
                     *  itself. */
                    throw (new DataValidationFailed())->setMessageContext(
                        [
                            'atUri' => $this->documentURI,
                            'atLine' => $xinclude->getLineNo(),
                            'forKey' => $xpointer,
                            'extraMessage' =>
                                ($xinclude->hasAttribute('href')
                                 ? ("XIncluded document "
                                    . "\"{$doc->documentURI}\" ")
                                 : "document ")
                            . "has no ID \"$xpointer\""
                        ]
                    );
                }
            }
        }

        if ($loadFlags & self::XINCLUDE_AFTER_LOAD) {
            try {
                $this->xinclude($this->libxmlOptions_);
            } catch (\ErrorException $e) {
                /* xinclude() may generate a warning if the file to include is
                 * not found, even when a fallback is defined. So this warning
                 * should be ignored. */
                if (strpos($e->getMessage(), 'warning') === false) {
                    throw $e;
                }
            }

            if ($loadFlags & self::VALIDATE_AFTER_XINCLUDE) {
                (new DocumentValidator())->validate($this);
            }
        }

        if ($loadFlags & self::FORMAT_AND_REPARSE) {
            (new DocumentModifier())->reparse($this);
        }
    }

    /// Perform any initialization to be done after document loading
    protected function afterLoad(): void
    {
        $this->clearCache();

        /** Add file:// protocol to the `documentURI` property if it has an
         *  absolute path and no other protocol given. */
        if ($this->documentURI[0] == '/') {
            $this->documentURI = "file://$this->documentURI";
        }

        $this->applyLoadFlags($this->loadFlags_);
    }

    private function addSchemaLocations(iterable $schemaLocationsMap): void
    {
        $documentElement = $this->documentElement;

        if ($documentElement->hasAttributeNS(self::XSI_NS, 'schemaLocation')) {
            $schemaLocationsMap2 = ConverterPool::pairsToMap(
                $documentElement->getAttributeNS(self::XSI_NS, 'schemaLocation')
            );

            foreach ($schemaLocationsMap as $nsName => $schemaUri) {
                $schemaLocationsMap2[$nsName] = $schemaUri;
            }

            $documentElement->setAttributeNS(
                self::XSI_NS,
                'xsi:schemaLocation',
                ConverterPool::mapToPairs($schemaLocationsMap2)
            );
        } else {
            $documentElement->setAttributeNS(
                self::XSI_NS,
                'xsi:schemaLocation',
                ConverterPool::mapToPairs($schemaLocationsMap)
            );
        }
    }
}
