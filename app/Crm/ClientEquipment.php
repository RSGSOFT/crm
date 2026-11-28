<?php

declare(strict_types=1);

namespace App\Crm;

use App\Models\CompanyProduct;
use App\Models\Profile;

/**
 * What a client has, as plain lines for the model: it helps to name the device a message is about.
 */
final class ClientEquipment
{
    /**
     * Everything we know about the client for the model, in tags: the description an admin wrote and the equipment.
     * Empty when nothing is recorded.
     */
    public static function context(?int $companyId): string
    {
        $about = trim(mb_substr(Profile::briefOf(Profile::COMPANY, $companyId), 0, 3000));
        $equipment = self::lines($companyId);

        return ($about === '' ? '' : '<about_client>'."\n".$about."\n".'</about_client>'."\n\n")
            .($equipment === '' ? '' : '<client_equipment>'."\n".$equipment."\n".'</client_equipment>'."\n\n");
    }

    /**
     * One line per product: "CAS CL5200 (scale), 4 pcs, Chilonzor". Empty when nothing is recorded.
     */
    public static function lines(?int $companyId): string
    {
        if ($companyId === null) {
            return '';
        }

        return CompanyProduct::where('company_id', $companyId)
            ->with(['product', 'location'])
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->filter(fn (CompanyProduct $holding): bool => $holding->product !== null)
            ->map(fn (CompanyProduct $holding): string => $holding->product->fullName()
                .' ('.$holding->product->category->value.'), '.$holding->quantity.' pcs'
                .($holding->location !== null ? ', '.$holding->location->name : ''))
            ->implode("\n");
    }
}
