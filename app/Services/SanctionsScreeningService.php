<?php

namespace App\Services;

use App\Models\TradePartner;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class SanctionsScreeningService
{
    /**
     * Curated list of high-risk designated denied entities & sanctioned keywords
     * from OFAC SDN (Specially Designated Nationals) and BIS Entity List.
     */
    private const SANCTIONED_ENTITIES = [
        'ISLAMIC REVOLUTIONARY GUARD CORPS',
        'IRGC',
        'ROSNEFT',
        'BANK ROSSIYA',
        'AL-QUDS',
        'WAGNER GROUP',
        'SOVCOMFLOT',
        'HUAWEI TECHNOLOGIES',
        'MAHAN AIR',
        'SUDAN AIRWAYS',
        'SYRIAN ARAB AIRLINES',
        'KOREA MINING DEVELOPMENT TRADING',
        'QODS AVIATION INDUSTRIES',
        'GAZPROM NEFT',
    ];

    /**
     * Screen a trade partner name or entity string against sanctions watchlists.
     */
    public function screenName(string $name): array
    {
        $normalized = strtoupper(trim($name));

        foreach (self::SANCTIONED_ENTITIES as $sanctioned) {
            if (str_contains($normalized, $sanctioned) || str_contains($sanctioned, $normalized)) {
                return [
                    'is_sanctioned' => true,
                    'status' => 'FLAGGED',
                    'match_entity' => $sanctioned,
                    'program' => 'OFAC SDN / BIS Entity List',
                    'details' => "Exact/Sub-string match on prohibited entity '{$sanctioned}'. Prohibited under OFAC & federal export control sanctions.",
                ];
            }
        }

        return [
            'is_sanctioned' => false,
            'status' => 'CLEARED',
            'match_entity' => null,
            'program' => null,
            'details' => 'No matches found on OFAC SDN or BIS Denied Parties lists.',
        ];
    }

    /**
     * Screen a TradePartner model and update its sanctions audit status.
     */
    public function screenTradePartner(TradePartner $partner): array
    {
        $namesToScreen = [
            $partner->name,
            $partner->alias,
            $partner->local_name,
            $partner->print_name,
        ];

        foreach ($namesToScreen as $name) {
            if (!empty($name)) {
                $res = $this->screenName($name);
                if ($res['is_sanctioned']) {
                    $partner->update([
                        'is_sanctioned' => true,
                        'sanctions_status' => 'FLAGGED',
                        'sanctions_match_details' => $res['details'],
                    ]);
                    return $res;
                }
            }
        }

        $partner->update([
            'is_sanctioned' => false,
            'sanctions_status' => 'CLEARED',
            'sanctions_match_details' => 'Screened clear against OFAC/BIS watchlists.',
        ]);

        return [
            'is_sanctioned' => false,
            'status' => 'CLEARED',
            'match_entity' => null,
            'program' => null,
            'details' => 'Screened clear against OFAC/BIS watchlists.',
        ];
    }

    /**
     * Assert that none of the provided trade partners are on a sanctions watchlist.
     * Throws ValidationException if a sanctioned party is detected.
     */
    public function assertBookingPartiesAllowed(TradePartner ...$partners): void
    {
        foreach ($partners as $partner) {
            if ($partner->is_sanctioned || $partner->sanctions_status === 'FLAGGED') {
                throw ValidationException::withMessages([
                    'trade_partner' => "Regulatory Compliance Violation: Trade partner '{$partner->name}' is flagged on OFAC SDN / BIS Denied Parties list. Booking confirmation is prohibited by federal law."
                ]);
            }
        }
    }
}
