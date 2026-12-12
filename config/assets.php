<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Asset categories
    |--------------------------------------------------------------------------
    |
    | The built-in category catalogue for the Assets & Net Worth module. Each
    | category declares the subtypes a user can pick and the valuation methods
    | that make sense for it. Category metadata is guidance only: every
    | valuation still stores the method that was actually used.
    |
    */

    'categories' => [
        'real_estate' => [
            'label' => 'Real estate',
            'subtypes' => [
                'primary_home' => 'Primary home',
                'secondary_home' => 'Secondary home',
                'apartment' => 'Apartment / flat',
                'plot' => 'Plot',
                'agricultural_land' => 'Agricultural land',
                'shop' => 'Shop',
                'office' => 'Office',
                'warehouse' => 'Warehouse',
                'industrial_property' => 'Industrial property',
                'other_property' => 'Other property',
            ],
            'valuation_methods' => [
                'manual_market_estimate',
                'professional_appraisal',
                'comparable_market_data',
            ],
        ],

        'vehicles' => [
            'label' => 'Vehicles',
            'subtypes' => [
                'car' => 'Car',
                'motorcycle' => 'Motorcycle / scooter',
                'bicycle' => 'Bicycle',
                'electric_vehicle' => 'Electric vehicle',
                'commercial_vehicle' => 'Commercial vehicle',
                'truck' => 'Truck',
                'bus' => 'Bus',
                'tractor' => 'Tractor',
                'trailer' => 'Trailer',
                'boat' => 'Boat',
                'other_vehicle' => 'Other vehicle',
            ],
            'valuation_methods' => [
                'manual_market_estimate',
                'provider_estimate',
                'comparable_market_data',
            ],
        ],

        'solar_energy' => [
            'label' => 'Solar & energy',
            'subtypes' => [
                'rooftop_solar' => 'Rooftop solar',
                'commercial_solar_plant' => 'Commercial solar plant',
                'inverter' => 'Inverter',
                'battery_storage' => 'Battery storage',
                'generator' => 'Generator',
                'other_energy_system' => 'Other energy system',
            ],
            'valuation_methods' => [
                'depreciated_cost',
                'replacement_value',
                'professional_appraisal',
            ],
        ],

        'precious_valuables' => [
            'label' => 'Precious metals & valuables',
            'subtypes' => [
                'gold' => 'Gold',
                'jewellery' => 'Jewellery',
                'silver' => 'Silver',
                'coins' => 'Coins',
                'collectibles' => 'Collectibles',
                'artwork' => 'Artwork',
                'other_valuable' => 'Other valuable',
            ],
            'valuation_methods' => [
                'quantity_market_rate',
                'professional_appraisal',
                'manual_market_estimate',
            ],
        ],

        'business_equipment' => [
            'label' => 'Business equipment',
            'subtypes' => [
                'machinery' => 'Machinery',
                'tools' => 'Tools',
                'computers' => 'Computers',
                'servers' => 'Servers',
                'office_equipment' => 'Office equipment',
                'furniture' => 'Furniture',
                'production_equipment' => 'Production equipment',
            ],
            'valuation_methods' => [
                'depreciated_cost',
                'replacement_value',
                'manual_market_estimate',
            ],
        ],

        'household' => [
            'label' => 'Household assets',
            'subtypes' => [
                'furniture' => 'Furniture',
                'appliances' => 'Appliances',
                'electronics' => 'Electronics',
                'other_durable' => 'Other durable goods',
            ],
            'valuation_methods' => [
                'depreciated_cost',
                'manual_market_estimate',
            ],
        ],

        'other' => [
            'label' => 'Other tangible assets',
            'subtypes' => [],
            'valuation_methods' => [
                'manual_market_estimate',
                'professional_appraisal',
                'other',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Portfolio scopes and lifecycle statuses
    |--------------------------------------------------------------------------
    */

    'scopes' => [
        'personal' => 'Personal',
        'family' => 'Family',
        'business' => 'Business',
    ],

    'statuses' => [
        'draft' => 'Draft',
        'active' => 'Active',
        'under_maintenance' => 'Under maintenance',
        'inactive' => 'Inactive',
        'sold' => 'Sold',
        'transferred' => 'Transferred',
        'disposed' => 'Disposed',
        'written_off' => 'Written off',
        'archived' => 'Archived',
    ],

    /*
    |--------------------------------------------------------------------------
    | Valuation methods
    |--------------------------------------------------------------------------
    */

    'valuation_methods' => [
        'manual_market_estimate' => 'Manual market estimate',
        'professional_appraisal' => 'Professional appraisal',
        'comparable_market_data' => 'Comparable market data',
        'provider_estimate' => 'Provider estimate',
        'depreciated_cost' => 'Depreciated cost',
        'replacement_value' => 'Replacement value',
        'quantity_market_rate' => 'Quantity × market rate',
        'ai_assisted' => 'AI-assisted estimate',
        'other' => 'Other',
    ],

    /*
    |--------------------------------------------------------------------------
    | Freshness
    |--------------------------------------------------------------------------
    |
    | A valuation older than this many days is flagged as stale in reports.
    |
    */

    'stale_after_days' => 365,

];
