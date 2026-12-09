<?php

declare(strict_types=1);

namespace App\SharedKernel\Presentation\Twig\Extension;

use DH\Auditor\Model\Entry;
use DH\Auditor\Provider\Doctrine\Persistence\Reader\Reader;
use Twig\Attribute\AsTwigFunction;

class AuditHistoryExtension
{
    public function __construct(
        private readonly Reader $reader,
    ) {
    }

    /**
     * @return Entry[]
     */
    #[AsTwigFunction('vgr_audit_history')]
    public function getAuditHistory(string $entityClass, int $id, int $limit = 10): array
    {
        try {
            $query = $this->reader->createQuery($entityClass, [
                'object_id' => $id,
                'page_size' => $limit,
                'page' => 1,
            ]);

            return $query->execute();
        } catch (\Throwable) {
            return [];
        }
    }
}
