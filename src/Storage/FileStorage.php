<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Storage;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Idempotency\IdempotencyKey;
use SiloKit\Contracts\Time\Timestamp;

/**
 * A Silo's files (adoption track D38 T3.1, D44; rules storage.*; lifecycle `storage-object`;
 * operations storeObject, findStorageObject, getStorageObject, readStorageObject,
 * deleteStorageObject, extendStorageRetention, setCurrentStore). module-storage implements it;
 * applications reach it through Core (`$kit->extension('storage')`).
 *
 * Every call is Policy-checked on resource `storage_object` (WRITE, READ, DELETE, RETAIN; CONFIGURE on
 * `storage_store`) in the context Silo, and audited per rule storage.audit. Files are served by the
 * application from its own host; buckets stay private.
 *
 * Arrays are contracts documents: storage/object, storage/store.
 */
interface FileStorage
{
    /**
     * Stores a file. The server measures it, checks it (rule storage.write), computes its SHA-256 and
     * writes it to the Silo's current store. A key that exists is replaced by a new object.
     *
     * @param array<string, mixed> $request contracts storage/write-request
     * @param resource $content readable stream of the bytes
     * @throws \SiloKit\Contracts\Error\SiloKitException VALIDATION_FAILED, POLICY_DENIED, STORAGE_UNAVAILABLE
     */
    public function store(SiloContext $context, array $request, $content, IdempotencyKey $key): array;

    /** The Silo's object with this key, or null; exact match only. */
    public function find(SiloContext $context, StorageKey $key): ?array;

    /** @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND */
    public function object(SiloContext $context, Id $objectId): array;

    /**
     * The file's bytes, only after they match the object's SHA-256 (rule storage.read). The caller
     * closes the stream.
     *
     * @return resource
     * @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND, STORAGE_UNAVAILABLE
     */
    public function read(SiloContext $context, Id $objectId);

    /**
     * Deletes a file (rule storage.delete). A provider failure leaves it `deleting` for a retry; the
     * caller is not failed.
     *
     * @throws \SiloKit\Contracts\Error\SiloKitException INVALID_TRANSITION (retained), RESOURCE_NOT_FOUND
     */
    public function delete(SiloContext $context, Id $objectId, string $reason, IdempotencyKey $key): array;

    /** Rule storage.retention: only later, never in the past. */
    public function extendRetention(SiloContext $context, Id $objectId, Timestamp $retainUntil, string $reason, IdempotencyKey $key): array;

    /** Sends the Silo's new writes to another configured store (rule storage.store). Returns the store. */
    public function setCurrentStore(SiloContext $context, string $storeId, string $reason, IdempotencyKey $key): array;

    /**
     * Retries removal of objects left `deleting`; returns how many became `deleted`. Run by the operator
     * until `module-workflow` schedules it.
     */
    public function retryDeletions(SiloContext $context, int $limit = 100): int;
}
