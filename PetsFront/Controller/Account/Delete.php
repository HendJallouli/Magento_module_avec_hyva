<?php

declare(strict_types=1);

namespace Terranimo\PetsFront\Controller\Account;

use Magento\Customer\Model\Session;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Psr\Log\LoggerInterface;
use Terranimo\PetManager\Model\Animal;
use Terranimo\PetManager\Model\ResourceModel\Animal as AnimalResource;

class Delete extends Action implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        private readonly Session $customerSession,
        private readonly Animal $animalModel,
        private readonly AnimalResource $animalResource,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        if (!$this->customerSession->isLoggedIn()) {
            return $this->resultRedirectFactory->create()->setPath('customer/account/login');
        }

        $customerId = (int)$this->customerSession->getCustomerId();
        $petId = (int)$this->getRequest()->getParam('pet_id');

        if ($petId <= 0) {
            $this->messageManager->addErrorMessage(__('Animal introuvable.'));
            return $this->resultRedirectFactory->create()->setPath('petsfront/account/index');
        }

        $animal = clone $this->animalModel;
        $this->animalResource->load($animal, $petId);

        if (!$animal->getId() || (int)$animal->getData('customer_id') !== $customerId) {
            return $this->resultRedirectFactory->create()->setPath('noroute');
        }

        try {
            $this->animalResource->delete($animal);
            $this->messageManager->addSuccessMessage(__('Animal supprime.'));
        } catch (\Throwable $exception) {
            $this->logger->error('Unable to delete petsfront animal', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('Impossible de supprimer cet animal pour le moment.'));
        }

        return $this->resultRedirectFactory->create()->setPath('petsfront/account/index', ['status' => 'deleted']);
    }
}
