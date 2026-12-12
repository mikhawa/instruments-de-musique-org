<?php

declare(strict_types=1);

namespace App\Admin\Filter;

use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Filter\FilterInterface;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FieldDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FilterDataDto;
use EasyCorp\Bundle\EasyAdminBundle\Filter\FilterTrait;
use EasyCorp\Bundle\EasyAdminBundle\Form\Filter\Type\NullFilterType;

/**
 * Filtre « administrateurs / clients » sur la colonne JSON `roles` (ROLE_ADMIN est stocké en clair).
 */
final class AdministratorFilter implements FilterInterface
{
    use FilterTrait;

    public const ADMINISTRATORS = 'admins';
    public const CUSTOMERS = 'clients';

    public static function new(string $propertyName = 'roles', string $label = 'Profil'): self
    {
        $filter = (new self())
            ->setFilterFqcn(self::class)
            ->setProperty($propertyName)
            ->setLabel($label)
            ->setFormType(NullFilterType::class);
        $filter->dto->setFormTypeOption('choices', [
            'Administrateurs' => self::ADMINISTRATORS,
            'Clients' => self::CUSTOMERS,
        ]);

        return $filter;
    }

    public function apply(QueryBuilder $queryBuilder, FilterDataDto $filterDataDto, ?FieldDto $fieldDto, EntityDto $entityDto): void
    {
        $column = \sprintf('%s.%s', $filterDataDto->getEntityAlias(), $filterDataDto->getProperty());
        $operator = self::ADMINISTRATORS === $filterDataDto->getValue() ? 'LIKE' : 'NOT LIKE';

        $queryBuilder
            ->andWhere(\sprintf('%s %s :role_admin_pattern', $column, $operator))
            ->setParameter('role_admin_pattern', '%"ROLE_ADMIN"%');
    }
}
