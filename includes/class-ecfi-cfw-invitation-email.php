<?php
/**
 * Builds and sends the collaborator invitation email (Draft/Send Email buttons).
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hardcoded invitation-email template plus mailto:/wp_mail() senders.
 *
 * The template is intentionally not configurable — building a settings UI for
 * it is explicitly out of scope for this item.
 */
class ECFI_CFW_Invitation_Email {

	/**
	 * Builds the collaborator's personal token link.
	 *
	 * Uses the exact same convention as ECFI_CFW_Export::generate(), so links
	 * are consistent across the export and the invitation email.
	 *
	 * @param string $token Collaborator token.
	 * @return string
	 */
	public static function token_link( string $token ): string {
		return home_url( '/' ) . '?ecfi_token=' . $token;
	}

	/**
	 * Returns the fixed email subject.
	 *
	 * @return string
	 */
	private static function subject(): string {
		return __( 'ECFI Community Foundation Data Review', 'ecfi-cf-workflow' );
	}

	/**
	 * Builds the email body with placeholders substituted.
	 *
	 * @param string $name  Collaborator name.
	 * @param string $token Collaborator token.
	 * @return string
	 */
	private static function body( string $name, string $token ): string {
		$lines = array(
			sprintf(
				/* translators: %s: collaborator name */
				__( 'Dear %s,', 'ecfi-cf-workflow' ),
				$name
			),
			'',
			__( "We would like to invite you to review and update the community\nfoundation data for your country in ECFI's database.", 'ecfi-cf-workflow' ),
			'',
			__( 'Please use your personal link below to access the review tool:', 'ecfi-cf-workflow' ),
			self::token_link( $token ),
			'',
			__( "If you have any questions, please contact Kamil at\nkamil@communityfoundations.eu.", 'ecfi-cf-workflow' ),
			'',
			__( 'Best wishes,', 'ecfi-cf-workflow' ),
			__( 'The ECFI Team', 'ecfi-cf-workflow' ),
		);

		// CRLF line endings — required for correct rendering in mailto: compose
		// windows in most desktop mail clients, including Outlook.
		return implode( "\r\n", $lines );
	}

	/**
	 * Builds a mailto: URL pre-filled with the invitation subject/body for one
	 * collaborator. Used by the "Draft Email" button — this never triggers a
	 * server-side send and must never be treated as evidence an email went out.
	 *
	 * @param object $collaborator Row from wp_cf_collaborators.
	 * @return string
	 */
	public static function mailto_url( object $collaborator ): string {
		if ( empty( $collaborator->email ) ) {
			return '';
		}

		return sprintf(
			'mailto:%s?subject=%s&body=%s',
			rawurlencode( $collaborator->email ),
			rawurlencode( self::subject() ),
			rawurlencode( self::body( $collaborator->name, $collaborator->token ) )
		);
	}

	/**
	 * Sends the invitation email immediately via wp_mail(). Used by the
	 * "Send Email" button and the "Send invitation email" bulk action.
	 *
	 * @param object $collaborator Row from wp_cf_collaborators.
	 * @return bool True on success, false on failure.
	 */
	public static function send( object $collaborator ): bool {
		if ( empty( $collaborator->email ) ) {
			return false;
		}

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );

		return wp_mail(
			$collaborator->email,
			self::subject(),
			self::body( $collaborator->name, $collaborator->token ),
			$headers
		);
	}
}
