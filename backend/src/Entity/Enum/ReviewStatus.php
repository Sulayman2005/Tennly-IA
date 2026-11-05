<?php

namespace App\Entity\Enum;

/**
 * Statut de modération d'un avis client (voir Review).
 */
enum ReviewStatus: string
{
    case PENDING = 'pending';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
}
