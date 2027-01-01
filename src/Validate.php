<?php
/**
 * Checks a plugin-kit.json file against the schema, with the keys other packages add.
 *
 * @package PlinthStack\PluginKit
 */

namespace PlinthStack\PluginKit;

use JsonSchema\Validator;
use RuntimeException;

/**
 * Validates plugin-kit.json files.
 */
class Validate {

	/**
	 * Returns the problems found in a plugin-kit.json file.
	 *
	 * @param string $path Path to the file.
	 * @return string[] One message per problem, each naming its field; empty when valid.
	 */
	public static function errors( string $path ): array {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return array( "{$path}: file not found" );
		}

		$data = json_decode( (string) file_get_contents( $path ) );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return array( "{$path}: " . json_last_error_msg() );
		}

		try {
			$schema = Extensions::schema();
		} catch ( RuntimeException $exception ) {
			return array( $exception->getMessage() );
		}
		$validator = new Validator();
		$validator->validate( $data, $schema );

		$errors = array();
		foreach ( $validator->getErrors() as $error ) {
			$property = is_array( $error ) && is_string( $error['property'] ?? null ) ? $error['property'] : '';
			$message  = is_array( $error ) && is_string( $error['message'] ?? null ) ? $error['message'] : 'invalid';
			$errors[] = ( '' !== $property ? $property : '(root)' ) . ": {$message}";
		}
		return $errors;
	}
}
