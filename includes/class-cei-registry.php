<?php
/**
 * CEI_Registry
 * Central registry for data providers and transformers.
 * All providers and transformers must be registered here before use.
 */
defined('ABSPATH') || exit;

class CEI_Registry {
    private static $providers    = [];
    private static $transformers = [];

    /**
     * Register a data provider.
     *
     * @param CEI_Data_Provider $provider The provider instance.
     * @throws Exception If provider ID is already registered.
     */
    public static function register(CEI_Data_Provider $provider): void {
        $id = $provider->get_id();
        if (isset( self::$providers[ $id ] ) ) {
            throw new Exception(
                sprintf(
                    /* translators: %s: provider ID */
                    __( 'Provider "%s" is already registered.', 'custom-export-import' ),
                    $id
                )
            );
        }
        self::$providers[ $id ] = $provider;
    }

    /**
     * Get a registered provider by ID.
     *
     * @param string $id The provider ID.
     * @return CEI_Data_Provider|null The provider, or null if not found.
     */
    public static function get_provider( string $id ): ?CEI_Data_Provider {
        return self::$providers[ $id ] ?? null;
    }

    /**
     * Get all registered providers.
     *
     * @return CEI_Data_Provider[]
     */
    public static function get_providers(): array {
        return self::$providers;
    }

    /**
     * Register a data transformer.
     *
     * @param CEI_Transformer $transformer The transformer instance.
     */
    public static function register_transformer( CEI_Transformer $transformer ): void {
        self::$transformers[ $transformer->get_id() ] = $transformer;
    }

    /**
     * Get all registered transformers.
     *
     * @return CEI_Transformer[]
     */
    public static function get_transformers(): array {
        return self::$transformers;
    }
}
