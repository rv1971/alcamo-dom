<?php

namespace alcamo\dom;

use alcamo\xml\NamespaceConstantsInterface;

/**
 * @brief Class able to create a document from a URI
 *
 * @date Last reviewed 2025-09-15
 */
interface DocumentFactoryInterface extends
    HavingBaseUriInterface,
    NamespaceConstantsInterface
{
    /**
     * @brief Create a document or element from a URI
     *
     * @param $uri string|UriInterface URI to get the data from.
     *
     * @param $class Explicit PHP class to use for the new document.
     *
     * @param $useCache
     * - If `true`, use the cache.
     * - If `false`, do not use the cache.
     * - If `null`, use the cache iff $uri is absolute.
     *
     * @param $loadFlags OR-Combination of the load constants in the
     * alcamo::dom::Document class. If not given, an implementation-dependent
     * is used.
     *
     * @param $libxmlOptions See $options in
     * [DOMDocument::load()](https://www.php.net/manual/en/domdocument.load). If
     * not given, an implementation-dependent is used.
     *
     * @param $schemaLocationsMap Map of namespace names to schema locations
     * to add to xsi:schemaLocation. Items replace existing items with the
     * same namespace name.
     *
     * @return
     * - If $uri has no fragment, an alcamo::dom::Document.
     * - Otherwise, if $uri has a fragment and the document contains an
     *   element with an ID equal to the fragment, that element.
     * - Otherwise `null`.
     */
    public function createFromUri(
        $uri,
        ?string $class = null,
        ?bool $useCache = null,
        ?int $loadFlags = null,
        ?int $libXmloptions = null,
        ?iterable $schemaLocationsMap = null
    ): ?\DOMNode;
}
