<?php
/**
 * CEI_Transformer
 * Abstract base for all data transformers.
 * Transformers modify data during export or import (e.g., encrypt, normalize, map fields).
 */
defined('ABSPATH') || exit;

abstract class CEI_Transformer {
    abstract public function get_id(): string;

    /**
     * Transform data during export or import.
     * @param array $data    The data array.
     * @param array $context Context keys: 'direction' (export|import), 'post_id', 'provider_id'.
     * @return array Modified data.
     */
    abstract public function transform(array $data, array $context): array;
}
