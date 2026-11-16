<?php
/** CRM client adapter; localized at runtime. @package VideoWhisper */
defined( 'ABSPATH' ) || exit;
add_action(
	'init',
	static function () {
		VWS_CRM_Client_V1::register(
			array(
				'slug'        => 'ppv-live-webcams',
				'parent'      => 'live-webcams',
				'credentials' => static function () {
					$o = VWliveWebcams::getOptions();
					return array(
						'account_token' => ! empty( $o['vwsContactId'] ) && rtrim( $o['vwsRemoteURL'] ?? '', '/' ) === 'https://consult.videowhisper.com' ? ( $o['vwsToken'] ?? $o['vwsAccountToken'] ?? '' ) : '',
						'consent'       => false,
					); },
				'days_label'  => static function ( $days ) {
					/* translators: %d: days until the account's next trial deadline. */
					return sprintf( _n( '%d day remains until the next deadline.', '%d days remain until the next deadline.', $days, 'ppv-live-webcams' ), $days );
				},
				'labels'      => array(
					'disconnect_info'       => __( 'Disconnected locally. The provider could not confirm revocation; its limited site session will expire automatically. Contact support if you need it revoked sooner.', 'ppv-live-webcams' ),
					'title'                 => __( 'VideoWhisper account connection', 'ppv-live-webcams' ),
					'menu'                  => __( 'Account / trial status', 'ppv-live-webcams' ),
					'intro'                 => __( 'Review the connected account, trial time and support options. Trial pauses are enforced by the service; hiding a notice does not change account access.', 'ppv-live-webcams' ),
					'active'                => __( 'Active trial', 'ppv-live-webcams' ),
					'warning'               => __( 'Trial deadline approaching', 'ppv-live-webcams' ),
					'paused'                => __( 'Account paused', 'ppv-live-webcams' ),
					'verification_required' => __( 'Verify this website domain', 'ppv-live-webcams' ),
					'plan_changed'          => __( 'Your plan changed; the previous trial no longer applies', 'ppv-live-webcams' ),
					'legacy'                => __( 'Existing account; no trial restriction', 'ppv-live-webcams' ),
					'unavailable'           => __( 'Status needs review', 'ppv-live-webcams' ),
					/* translators: %s: a localized date or time. */
					'deadline'              => __( 'Next deadline: %s', 'ppv-live-webcams' ),
					/* translators: %d: remaining trial days. */
					'remaining'             => __( 'Days remaining until the next deadline: %d', 'ppv-live-webcams' ),
					/* translators: %s: a localized date or time. */
					'checked'               => __( 'Status checked: %s', 'ppv-live-webcams' ),
					'manage'                => __( 'My Accounts', 'ppv-live-webcams' ),
					'upgrade'               => __( 'Upgrade', 'ppv-live-webcams' ),
					'renew'                 => __( 'Renew / account details', 'ppv-live-webcams' ),
					'support'               => __( 'Contact support', 'ppv-live-webcams' ),
					'name'                  => __( 'Name', 'ppv-live-webcams' ),
					'email'                 => __( 'Contact email', 'ppv-live-webcams' ),
					'pin'                   => __( 'Confirmation or login code', 'ppv-live-webcams' ),
					'register'              => __( 'Register with VideoWhisper', 'ppv-live-webcams' ),
					'login'                 => __( 'Email me a login code', 'ppv-live-webcams' ),
					'confirm'               => __( 'Confirm connection', 'ppv-live-webcams' ),
					'consent'               => __( 'I agree to connect to VideoWhisper CRM and send this site URL, plugin identity and my submitted contact details to consult.videowhisper.com. Connecting is optional and does not grant paid services automatically.', 'ppv-live-webcams' ),
					'refresh'               => __( 'Save consent and refresh status', 'ppv-live-webcams' ),
					'verify'                => __( 'Verify domain', 'ppv-live-webcams' ),
					'restore'               => __( 'Show notices again', 'ppv-live-webcams' ),
					'disconnect'            => __( 'Disconnect this plugin', 'ppv-live-webcams' ),
					'failure'               => __( 'The connection action could not be completed. Check the connection details, code or provider configuration, then retry. Existing credentials were retained.', 'ppv-live-webcams' ),
					'benefit'               => __( 'Connection can provide support with site and plugin details already filled in. A reviewed organization trial may provide a limited Promptaur Pro service incentive when configured by VideoWhisper. No paid plugin is installed automatically, and this plugin remains usable without connecting.', 'ppv-live-webcams' ),
					'privacy'               => __( 'Privacy policy', 'ppv-live-webcams' ),
					'terms'                 => __( 'Terms', 'ppv-live-webcams' ),
					'stale'                 => __( 'This status may be out of date. Refresh it before relying on the displayed deadline.', 'ppv-live-webcams' ),
					'snooze'                => __( 'Hide for 24 hours', 'ppv-live-webcams' ),
					'hide'                  => __( 'Hide notices for this account', 'ppv-live-webcams' ),
					'proof_error'           => __( 'Connection proof rejected.', 'ppv-live-webcams' ),
				),
			)
		);
	},
	40
);
