<?php

declare(strict_types=1);

namespace Terranimo\PetsFront\Controller\Account;

use DateTimeImmutable;
use Magento\Customer\Model\Session;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\File\UploaderFactory;
use Magento\Framework\Filesystem;
use Psr\Log\LoggerInterface;
use Terranimo\PetManager\Model\Animal;
use Terranimo\PetManager\Model\Race;
use Terranimo\PetManager\Model\ResourceModel\Animal as AnimalResource;
use Terranimo\PetManager\Model\ResourceModel\Race as RaceResource;

class Save extends Action implements HttpPostActionInterface
{
    private const MAX_PHOTO_SIZE_BYTES = 2097152;
    private const ALLOWED_PHOTO_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'image/jpg',
    ];

    public function __construct(
        Context $context,
        private readonly Session $customerSession,
        private readonly Animal $animalModel,
        private readonly AnimalResource $animalResource,
        private readonly Race $raceModel,
        private readonly RaceResource $raceResource,
        private readonly Http $httpRequest,
        private readonly UploaderFactory $uploaderFactory,
        private readonly Filesystem $filesystem,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        if (!$this->customerSession->isLoggedIn()) {
            return $this->resultRedirectFactory->create()->setPath('customer/account/login');
        }

        $data = $this->getRequest()->getParams();
        $customerId = (int)$this->customerSession->getCustomerId();
        $petId = (int)($data['pet_id'] ?? 0);

        $animal = clone $this->animalModel;
        if ($petId > 0) {
            $this->animalResource->load($animal, $petId);
            if (!$animal->getId() || (int)$animal->getData('customer_id') !== $customerId) {
                return $this->resultRedirectFactory->create()->setPath('noroute');
            }
        }

        $animalType = strtolower(trim((string)($data['animal_type'] ?? '')));
        $gender = strtoupper(trim((string)($data['gender'] ?? '')));
        $raceId = (int)($data['race_id'] ?? 0);
        $birthDate = trim((string)($data['birth_date'] ?? ''));
        $weight = (float)($data['weight'] ?? 0);

        $redirectParams = $petId > 0 ? ['id' => $petId] : [];

        if (!in_array($animalType, ['dog', 'cat'], true)) {
            $this->messageManager->addErrorMessage(__('Le type est obligatoire.'));
            return $this->resultRedirectFactory->create()->setPath('petsfront/account/edit', $redirectParams);
        }

        if (!in_array($gender, ['M', 'F'], true)) {
            $this->messageManager->addErrorMessage(__('Le genre est obligatoire.'));
            return $this->resultRedirectFactory->create()->setPath('petsfront/account/edit', $redirectParams);
        }

        if ($raceId <= 0) {
            $this->messageManager->addErrorMessage(__('La race est obligatoire.'));
            return $this->resultRedirectFactory->create()->setPath('petsfront/account/edit', $redirectParams);
        }

        if ($birthDate === '') {
            $this->messageManager->addErrorMessage(__('La date de naissance est obligatoire.'));
            return $this->resultRedirectFactory->create()->setPath('petsfront/account/edit', $redirectParams);
        }

        $birthDateObject = DateTimeImmutable::createFromFormat('Y-m-d', $birthDate);
        if (!$birthDateObject || $birthDateObject->format('Y-m-d') !== $birthDate) {
            $this->messageManager->addErrorMessage(__('La date de naissance est invalide.'));
            return $this->resultRedirectFactory->create()->setPath('petsfront/account/edit', $redirectParams);
        }

        if ($birthDateObject > new DateTimeImmutable('today')) {
            $this->messageManager->addErrorMessage(__('La date de naissance ne peut pas etre dans le futur.'));
            return $this->resultRedirectFactory->create()->setPath('petsfront/account/edit', $redirectParams);
        }

        if ($weight <= 0) {
            $this->messageManager->addErrorMessage(__('Le poids doit etre superieur a 0.'));
            return $this->resultRedirectFactory->create()->setPath('petsfront/account/edit', $redirectParams);
        }

        $race = clone $this->raceModel;
        $this->raceResource->load($race, $raceId);
        $raceType = strtolower((string)$race->getData('type'));
        if (!$race->getId() || !(bool)$race->getData('is_active')) {
            $this->messageManager->addErrorMessage(__('La race selectionnee est indisponible.'));
            return $this->resultRedirectFactory->create()->setPath('petsfront/account/edit', $redirectParams);
        }

        if ($raceType !== $animalType) {
            $this->messageManager->addErrorMessage(__('La race ne correspond pas au type selectionne.'));
            return $this->resultRedirectFactory->create()->setPath('petsfront/account/edit', $redirectParams);
        }

        $animal->setData('customer_id', $customerId);
        $animal->setData('name', null);
        $animal->setData('race_id', $raceId);
        $animal->setData('animal_type', $animalType);
        $animal->setData('gender', $gender);
        $animal->setData('birth_date', $birthDate);
        $animal->setData('weight', $weight);
        $animal->setData('is_active', 1);

        try {
            $animal->setData('photo', $this->uploadPhoto((string)$animal->getData('photo')));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
            return $this->resultRedirectFactory->create()->setPath('petsfront/account/edit', $redirectParams);
        }

        try {
            $this->animalResource->save($animal);
            $this->messageManager->addSuccessMessage(__('Animal enregistre.'));
        } catch (\Throwable $exception) {
            $this->logger->error('Unable to save petsfront animal', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('Impossible d\'enregistrer cet animal pour le moment.'));
            return $this->resultRedirectFactory->create()->setPath('petsfront/account/edit', $redirectParams);
        }

        return $this->resultRedirectFactory->create()->setPath('petsfront/account/index', ['status' => 'saved']);
    }

    private function uploadPhoto(string $currentPhotoPath): ?string
    {
        $file = $this->httpRequest->getFiles('photo');
        if (!is_array($file) || empty($file['name'])) {
            return $currentPhotoPath !== '' ? $currentPhotoPath : null;
        }

        $errorCode = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            return $currentPhotoPath !== '' ? $currentPhotoPath : null;
        }

        if ($errorCode !== UPLOAD_ERR_OK) {
            throw new LocalizedException(__('Impossible de televerser la photo.'));
        }

        $fileSize = (int)($file['size'] ?? 0);
        if ($fileSize <= 0 || $fileSize > self::MAX_PHOTO_SIZE_BYTES) {
            throw new LocalizedException(__('La photo doit faire 2MB maximum.'));
        }

        $tmpName = (string)($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_file($tmpName) || @getimagesize($tmpName) === false) {
            throw new LocalizedException(__('Veuillez televerser une image valide.'));
        }

        $mimeType = (string)(mime_content_type($tmpName) ?: '');
        if ($mimeType === '' || !in_array(strtolower($mimeType), self::ALLOWED_PHOTO_MIME_TYPES, true)) {
            throw new LocalizedException(__('Le format image doit etre JPG, PNG, GIF ou WEBP.'));
        }

        $uploader = $this->uploaderFactory->create(['fileId' => 'photo']);
        $uploader->setAllowCreateFolders(true);
        $uploader->setAllowRenameFiles(true);
        $uploader->setFilesDispersion(false);
        $uploader->setAllowedExtensions(['jpg', 'jpeg', 'png', 'gif', 'webp']);

        $mediaDirectory = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $targetPath = 'petmanager/photo';
        $mediaDirectory->create($targetPath);

        $result = $uploader->save($mediaDirectory->getAbsolutePath($targetPath));
        if (!$result || empty($result['file'])) {
            throw new LocalizedException(__('Impossible de sauvegarder la photo.'));
        }

        return $targetPath . '/' . ltrim((string)$result['file'], '/');
    }
}
