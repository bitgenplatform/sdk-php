<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The activity of a business — `activity` of the KYB questionnaire; `NONE` when none of the others applies */
final class BusinessActivity
{
    public const NONE = 'none';
    public const LAWYERS = 'lawyers';
    public const REAL_ESTATE = 'real_estate';
    public const CONSTRUCTION_PUBLIC_WORKS = 'construction_public_works';
    public const CHARM_INDUSTRY = 'charm_industry';
    public const DEFENSE_INDUSTRY = 'defense_industry';
    public const LUXURY_INDUSTRY = 'luxury_industry';
    public const DIAMOND_DEALER_PRECIOUS_METALS = 'diamond_dealer_precious_metals';
    public const GAMBLING = 'gambling';
    public const JEWELRY = 'jewelry';
    public const ART_MARKET_ANTIQUE_DEALER = 'art_market_antique_dealer';
    public const ENERGY = 'energy';
    public const OFFSHORE_SERVICE = 'offshore_service';
    public const HOTELS_RESTAURANTS = 'hotels_restaurants';
    public const TOBACCO = 'tobacco';
    public const CHEMICAL_INDUSTRY = 'chemical_industry';
    public const WEAPONS_DEFENSE_SECTOR = 'weapons_defense_sector';
    public const SHELL_BANK = 'shell_bank';
    public const NUCLEAR_MATERIAL_AND_ATOMIC_ENRICHMENT = 'nuclear_material_and_atomic_enrichment';
    public const ANONYMOUS_PAYMENT_METHODS = 'anonymous_payment_methods';
    public const MINING_OR_EXTRACTIVE_INDUSTRIES = 'mining_or_extractive_industries';
    public const RELIGIOUS_OR_POLITICAL_ACTIVITIES = 'religious_or_political_activities';
    public const EMBASSIES_CONSULATES = 'embassies_consulates';
    public const DOMICILIATION_SERVICES = 'domiciliation_services';
    public const NGOS_AND_ASSOCIATIONS = 'ngos_and_associations';

    /** Every value, in the order of the contract */
    public const VALUES = [
        self::NONE,
        self::LAWYERS,
        self::REAL_ESTATE,
        self::CONSTRUCTION_PUBLIC_WORKS,
        self::CHARM_INDUSTRY,
        self::DEFENSE_INDUSTRY,
        self::LUXURY_INDUSTRY,
        self::DIAMOND_DEALER_PRECIOUS_METALS,
        self::GAMBLING,
        self::JEWELRY,
        self::ART_MARKET_ANTIQUE_DEALER,
        self::ENERGY,
        self::OFFSHORE_SERVICE,
        self::HOTELS_RESTAURANTS,
        self::TOBACCO,
        self::CHEMICAL_INDUSTRY,
        self::WEAPONS_DEFENSE_SECTOR,
        self::SHELL_BANK,
        self::NUCLEAR_MATERIAL_AND_ATOMIC_ENRICHMENT,
        self::ANONYMOUS_PAYMENT_METHODS,
        self::MINING_OR_EXTRACTIVE_INDUSTRIES,
        self::RELIGIOUS_OR_POLITICAL_ACTIVITIES,
        self::EMBASSIES_CONSULATES,
        self::DOMICILIATION_SERVICES,
        self::NGOS_AND_ASSOCIATIONS,
    ];

    private function __construct()
    {
    }
}
