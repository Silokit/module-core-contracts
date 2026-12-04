<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Storage;

/**
 * One configured store: the adapter port for local disk, S3-compatible services and Google Cloud
 * Storage (contracts `storage/store`, D44 S6). Adapters implement this against module-core-contracts
 * only and pass module-storage's adapter conformance suite.
 *
 * Paths come from StorageRules::path() and nothing else. An adapter never makes content public, never
 * sets a public ACL and never returns a provider URL (rule storage.private). Every failure of the
 * provider, of its configuration or of its credentials is a SiloKitException STORAGE_UNAVAILABLE
 * (rule storage.unavailable), raised by the operation that needed the store, never at construction.
 */
interface ObjectStore
{
    /** The store_id this adapter serves. */
    public function storeId(): string;

    /**
     * Writes the whole stream at the path, replacing nothing: a path is written once.
     *
     * @param resource $content readable, positioned at the start
     * @throws \SiloKit\Contracts\Error\SiloKitException STORAGE_UNAVAILABLE
     */
    public function put(string $path, $content, int $sizeBytes, string $contentType): void;

    /**
     * The content at the path, as a readable stream positioned at the start; the caller closes it.
     *
     * @return resource
     * @throws \SiloKit\Contracts\Error\SiloKitException STORAGE_UNAVAILABLE, also when nothing is there
     */
    public function get(string $path);

    /**
     * Removes the content. Removing a path that holds nothing succeeds, so a retried delete converges.
     *
     * @throws \SiloKit\Contracts\Error\SiloKitException STORAGE_UNAVAILABLE
     */
    public function delete(string $path): void;

    /** @throws \SiloKit\Contracts\Error\SiloKitException STORAGE_UNAVAILABLE */
    public function exists(string $path): bool;
}
