<?php
defined( 'ABSPATH' ) || exit;

class CreativeHire_I18n {
    private static function map() {
        static $map = null;
        if ( $map === null ) {
            $source = __DIR__ . '/locale-map.php';
            $map = is_file( $source ) ? require $source : [
                'en' => [ '/contact', [] ],
                'sv' => [ '/se/kontakt', [] ],
            ];
        }
        return $map;
    }

    private static function code( $locale ) {
        $code = preg_split( '/[-_]/', strtolower( $locale ), 2 )[0];
        if ( $code === 'no' ) $code = 'nb';
        return isset( self::map()[ $code ] ) ? $code : 'en';
    }

    public static function language() {
        return self::code( get_locale() );
    }

    public static function support_url() {
        return 'https://mellowhire.com' . self::map()[ self::code( determine_locale() ) ][0];
    }

    public static function field_label( $id, $label ) {
        $map = self::map();
        $translated = $map[ self::language() ][1][ $id ] ?? '';
        if ( $translated === '' ) return $label;
        foreach ( $map as $entry ) {
            if ( ( $entry[1][ $id ] ?? null ) === $label ) return $translated;
        }
        return $label;
    }
}
