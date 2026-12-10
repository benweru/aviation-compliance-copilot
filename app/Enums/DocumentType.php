<?php

namespace App\Enums;

enum DocumentType: string
{
    case MedicalCertificate = 'medical_certificate';
    case Logbook = 'logbook';
    case IdentityDocument = 'identity_document';

    public function label(): string
    {
        return match ($this) {
            self::MedicalCertificate => 'Medical certificate',
            self::Logbook => 'Logbook',
            self::IdentityDocument => 'Identity document',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::MedicalCertificate => 'Medical',
            self::Logbook => 'Logbook',
            self::IdentityDocument => 'ID',
        };
    }
}
