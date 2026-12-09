<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Proof\Presentation\Web\Controller\Admin;

use App\BoundedContext\VideoGamesRecords\Proof\Domain\Entity\Picture;
use App\BoundedContext\VideoGamesRecords\Proof\Domain\Entity\Proof;
use App\SharedKernel\Presentation\Web\Controller\Admin\AbstractCRUDController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @extends AbstractCRUDController<Picture>
 */
class PictureAdminController extends AbstractCRUDController
{
    /**
     * A picture still used by a proof cannot be deleted (FK vgr_proof.picture_id):
     * refuse with an explicit message instead of the generic Sonata delete error.
     * Only the database row is deleted, the file stays in storage: deletion is reserved
     * to ROLE_PICTURE_DELETE, so that the file can be removed by hand from S3 if needed.
     */
    protected function preDelete(Request $request, object $object): ?Response
    {
        if (!$this->isGranted(self::ROLE_PICTURE_DELETE)) {
            $this->addFlash('sonata_flash_error', $this->trans('picture.delete.forbidden', [], 'VgrProofAdmin'));
            return new RedirectResponse($this->admin->generateObjectUrl('show', $object));
        }

        $nbProof = $this->getEntityManager()->getRepository(Proof::class)->count(['picture' => $object]);
        if ($nbProof === 0) {
            return null;
        }

        $this->addFlash(
            'sonata_flash_error',
            $this->trans('picture.delete.used_by_proof', ['%count%' => $nbProof], 'VgrProofAdmin')
        );

        return new RedirectResponse($this->admin->generateObjectUrl('show', $object));
    }
}
