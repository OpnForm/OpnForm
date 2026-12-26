<?php

declare(strict_types=1);

namespace App\Service\Billing;

final class Feature
{
    public const string BRANDING_REMOVAL = 'branding.removal';
    public const string WORKSPACES_MULTIPLE = 'workspaces.multiple';
    public const string INVITE_USER = 'invite_user';
    public const string CUSTOM_DOMAIN = 'custom_domain';
    public const string FORM_SUMMARY = 'form_summary';
    public const string FORM_ANALYTICS = 'form_analytics';
    public const string AI_FORM_GENERATION = 'ai.form_generation';
    public const string CUSTOM_SMTP = 'custom_smtp';
    public const string EMAIL_ADVANCED = 'integrations.email.advanced';
    public const string FILE_UPLOAD_ALLOWED_TYPES = 'file_upload.allowed_types';
    public const string EDITABLE_SUBMISSIONS = 'editable_submissions';
    public const string BRANDING_ADVANCED = 'branding.advanced';
    public const string CUSTOM_CODE = 'custom_code';
    public const string FORM_CUSTOM_CODE = 'form_custom_code';
    public const string FORM_VERSIONING = 'form_versioning';
    public const string ENABLE_IP_TRACKING = 'enable_ip_tracking';
    public const string PARTIAL_SUBMISSIONS = 'partial_submissions';
    public const string SSO_OIDC = 'sso.oidc';
    public const string ID_GENERATION = 'id_generation';

    public static function all(): array
    {
        return [
            self::BRANDING_REMOVAL,
            self::WORKSPACES_MULTIPLE,
            self::INVITE_USER,
            self::CUSTOM_DOMAIN,
            self::FORM_SUMMARY,
            self::FORM_ANALYTICS,
            self::AI_FORM_GENERATION,
            self::CUSTOM_SMTP,
            self::EMAIL_ADVANCED,
            self::FILE_UPLOAD_ALLOWED_TYPES,
            self::EDITABLE_SUBMISSIONS,
            self::BRANDING_ADVANCED,
            self::CUSTOM_CODE,
            self::FORM_CUSTOM_CODE,
            self::FORM_VERSIONING,
            self::ENABLE_IP_TRACKING,
            self::PARTIAL_SUBMISSIONS,
            self::SSO_OIDC,
            self::ID_GENERATION,
        ];
    }
}
