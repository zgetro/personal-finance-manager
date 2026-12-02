<?php

namespace App\Enums;

enum ConsentDataClass: string
{
    case OperationalTelemetry = 'operational_telemetry';
    case ProductAnalytics = 'product_analytics';
    case ServiceInterest = 'service_interest';
    case Recommendations = 'recommendations';
    case LeadSharing = 'lead_sharing';

    public function label(): string
    {
        return match ($this) {
            self::OperationalTelemetry => 'Operational telemetry',
            self::ProductAnalytics => 'Product analytics',
            self::ServiceInterest => 'Service-interest signals',
            self::Recommendations => 'Personalized recommendations',
            self::LeadSharing => 'Lead / contact sharing',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::OperationalTelemetry => 'App version, health, errors and coarse feature usage. Never transaction data.',
            self::ProductAnalytics => 'Locally calculated, coarse usage bands that help improve the product.',
            self::ServiceInterest => 'A service category you explicitly ask about, such as tax help.',
            self::Recommendations => 'Sponsored or organic professional recommendations based on permitted signals.',
            self::LeadSharing => 'Contact details shared with a chosen professional, after a one-time confirmation.',
        };
    }

    /**
     * @return array<int, array{value: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $class) => [
            'value' => $class->value,
            'label' => $class->label(),
            'description' => $class->description(),
        ], self::cases());
    }
}
