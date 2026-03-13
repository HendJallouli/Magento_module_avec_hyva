<?php

declare(strict_types=1);

namespace Terranimo\PetsFront\Block\Account;

use Magento\Customer\Model\Session;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\View\Element\Template\Context;
use Terranimo\PetManager\Model\ResourceModel\Animal\Collection as AnimalCollection;
use Terranimo\PetManager\Model\ResourceModel\Race\Collection as RaceCollection;
use Magento\Framework\View\Element\Template;

class PetsPage extends Template
{
	public function __construct(
		Context $context,
		private readonly Session $customerSession,
		private readonly AnimalCollection $animalCollection,
		private readonly RaceCollection $raceCollection,
		private readonly Json $json,
		private readonly FormKey $formKey,
		array $data = []
	) {
		parent::__construct($context, $data);
	}

	public function getListUrl(): string
	{
		return $this->getUrl('petsfront/account/index');
	}

	public function getEditUrl(): string
	{
		return $this->getUrl('petsfront/account/edit');
	}

	public function getSaveUrl(): string
	{
		return $this->getUrl('petsfront/account/save');
	}

	public function getDeleteUrl(): string
	{
		return $this->getUrl('petsfront/account/delete');
	}

	public function getFormKey(): string
	{
		return $this->formKey->getFormKey();
	}

	public function getPetsJson(): string
	{
		return $this->json->serialize($this->getPetsData());
	}

	public function getRacesByTypeJson(): string
	{
		return $this->json->serialize($this->getRacesByType());
	}

	public function getCurrentPetJson(): string
	{
		$petId = (int)$this->getRequest()->getParam('id');
		if ($petId <= 0) {
			return $this->json->serialize(null);
		}

		$customerId = (int)$this->customerSession->getCustomerId();
		if ($customerId <= 0) {
			return $this->json->serialize(null);
		}

		$collection = clone $this->animalCollection;
		$collection->addFieldToFilter('entity_id', ['eq' => $petId]);
		$collection->addFieldToFilter('customer_id', ['eq' => $customerId]);
		$collection->setPageSize(1);

		$animal = $collection->getFirstItem();
		if (!$animal->getId()) {
			return $this->json->serialize(null);
		}

		return $this->json->serialize([
			'id' => (int)$animal->getData('entity_id'),
			'type' => (string)$animal->getData('animal_type'),
			'gender' => (string)$animal->getData('gender'),
			'raceId' => (int)$animal->getData('race_id'),
			'birthDate' => (string)$animal->getData('birth_date'),
			'weight' => (string)$animal->getData('weight'),
			'photo' => $this->buildPhotoUrl((string)$animal->getData('photo')),
		]);
	}

	private function getPetsData(): array
	{
		$customerId = (int)$this->customerSession->getCustomerId();
		if ($customerId <= 0) {
			return [];
		}

		$raceMap = $this->getRaceMap();

		$collection = clone $this->animalCollection;
		$collection->addFieldToFilter('customer_id', ['eq' => $customerId]);
		$collection->addFieldToFilter('is_active', ['eq' => 1]);
		$collection->setOrder('entity_id', 'DESC');

		$pets = [];
		foreach ($collection as $animal) {
			$raceId = (int)$animal->getData('race_id');
			$raceData = $raceMap[$raceId] ?? ['label' => '', 'type' => (string)$animal->getData('animal_type')];
			$pets[] = [
				'id' => (int)$animal->getData('entity_id'),
				'type' => $raceData['type'] !== '' ? $raceData['type'] : (string)$animal->getData('animal_type'),
				'gender' => (string)$animal->getData('gender'),
				'race' => $raceData['label'],
				'raceId' => $raceId,
				'birthDate' => (string)$animal->getData('birth_date'),
				'weight' => (string)$animal->getData('weight'),
				'photo' => $this->buildPhotoUrl((string)$animal->getData('photo')),
			];
		}

		return $pets;
	}

	private function getRacesByType(): array
	{
		$collection = clone $this->raceCollection;
		$collection->addFieldToFilter('is_active', ['eq' => 1]);
		$collection->setOrder('label', 'ASC');

		$racesByType = [
			'dog' => [],
			'cat' => [],
		];

		foreach ($collection as $race) {
			$type = strtolower((string)$race->getData('type'));
			if (!isset($racesByType[$type])) {
				continue;
			}
			$racesByType[$type][] = [
				'id' => (int)$race->getData('entity_id'),
				'label' => (string)$race->getData('label'),
			];
		}

		return $racesByType;
	}

	private function getRaceMap(): array
	{
		$collection = clone $this->raceCollection;
		$collection->addFieldToFilter('is_active', ['eq' => 1]);

		$map = [];
		foreach ($collection as $race) {
			$map[(int)$race->getData('entity_id')] = [
				'label' => (string)$race->getData('label'),
				'type' => strtolower((string)$race->getData('type')),
			];
		}

		return $map;
	}

	private function buildPhotoUrl(string $photoPath): string
	{
		$photoPath = trim($photoPath);
		if ($photoPath === '') {
			return '';
		}

		if (str_starts_with($photoPath, 'http://') || str_starts_with($photoPath, 'https://')) {
			return $photoPath;
		}

		try {
			$baseMediaUrl = rtrim($this->getUrl('', ['_type' => \Magento\Framework\UrlInterface::URL_TYPE_MEDIA]), '/');
			return $baseMediaUrl . '/' . ltrim($photoPath, '/');
		} catch (LocalizedException) {
			return '';
		}
	}
}
