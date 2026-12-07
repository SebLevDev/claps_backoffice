<?php

declare(strict_types=1);

namespace Infra\EasyAdmin\Controller;

use Domain\MemberShip\InsuranceCertificate;
use EasyCorp\Bundle\EasyAdminBundle\Dto\BatchActionDto;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NullFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Infra\Symfony\Service\InsuranceCertificateMailer;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Infra\Symfony\Persistance\Doctrine\Entity\ClubYear;
use Infra\Symfony\Persistance\Doctrine\Entity\MemberShip;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Factory\FilterFactory;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Orm\EntityRepository;
use Infra\Symfony\Service\CsvService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[AdminRoute(path: '/memberships', name: 'membership')]
class MemberShipCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly CsvService $csvService,
        private readonly EntityManagerInterface $entityManager,
        private readonly InsuranceCertificateMailer $insuranceCertificateMailer,
        private readonly AdminUrlGenerator $adminUrlGenerator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return MemberShip::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('MemberShip')
            ->setEntityLabelInPlural('MemberShip')
            ->setSearchFields([
                'id',
                'subscriptionAmount',
                'member.firstname',
                'member.lastname',
                'member.email',
                'member.phone',
                'member.mobilePhone',
            ])
            ->setPaginatorPageSize(100)
            ->overrideTemplate('label/null', 'easy_admin/label_null.html.twig');
    }

    public function configureActions(Actions $actions): Actions
    {
        $export = Action::new('export', 'action.export')
            ->setIcon('fa fa-download')
            ->linkToCrudAction('export')
            ->setCssClass('btn')
            ->createAsGlobalAction();

        $renderInsurancePdf = Action::new('generateInsuranceDocument', 'Attestation')
            ->setIcon('fa fa-file-pdf')
            ->linkToCrudAction('generateInsuranceDocument')
            ->setHtmlAttributes(['title' => 'Télécharger l\'attestation de mutuelle'])
            ->displayIf(fn (MemberShip $entity) => null === $entity->getInsuranceBlockingReason());

        $sendInsurance = Action::new('sendInsurance', 'Envoyer')
            ->setIcon('fa fa-paper-plane')
            ->linkToCrudAction('sendInsurance')
            ->renderAsForm()
            ->setHtmlAttributes(['title' => 'Envoyer l\'attestation de mutuelle par email'])
            ->displayIf(fn (MemberShip $entity) => InsuranceCertificate::STATUS_TO_SEND === $entity->getInsuranceStatus());

        $resendInsurance = Action::new('resendInsurance', 'Renvoyer')
            ->setIcon('fa fa-rotate-right')
            ->linkToCrudAction('resendInsurance')
            ->renderAsForm()
            ->askConfirmation('Cette attestation a déjà été envoyée. La renvoyer quand même ?', 'Renvoyer')
            ->displayIf(fn (MemberShip $entity) => $entity->isInsuranceSent() && null === InsuranceCertificate::sendBlockingReason($entity));

        $sendInsuranceBatch = Action::new('sendInsuranceBatch', 'Envoyer les attestations')
            ->setIcon('fa fa-paper-plane')
            ->linkToCrudAction('sendInsuranceBatch')
            ->addCssClass('btn btn-primary')
            ->askConfirmation('Envoyer l\'attestation de mutuelle par email aux membres sélectionnés ? Celles déjà envoyées ou incomplètes seront ignorées.', 'Envoyer');

        return $actions
            ->add(Crud::PAGE_INDEX, $export)
            ->add(Crud::PAGE_INDEX, $renderInsurancePdf)
            ->add(Crud::PAGE_INDEX, $sendInsurance)
            ->add(Crud::PAGE_INDEX, $resendInsurance)
            ->addBatchAction($sendInsuranceBatch)
            ->add(Crud::PAGE_EDIT, $renderInsurancePdf)
            ->add(Crud::PAGE_DETAIL, $renderInsurancePdf)
            ->add(Crud::PAGE_DETAIL, $sendInsurance)
            ->add(Crud::PAGE_DETAIL, $resendInsurance);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('sections'))
            ->add(NullFilter::new('insuranceSentAt', 'Attestation mutuelle')->setChoiceLabels('Pas encore envoyée', 'Envoyée'));
    }

    public function createEntity(string $entityFqcn): object
    {
        $clubYear = $this->entityManager->getRepository(ClubYear::class)->findCurrentYear();

        $memberShip = new MemberShip();
        $memberShip->setClubYear($clubYear);

        return $memberShip;
    }

    public function configureFields(string $pageName): iterable
    {
        $clubYear = AssociationField::new('clubYear');
        $member = AssociationField::new('member');
        $sections = AssociationField::new('sections')
            ->setTemplatePath('admin/field/property_sections.html.twig');
        $startDate = DateField::new('startDate');
        $endDate = DateField::new('endDate');
        $subscriptionAmount = MoneyField::new('subscriptionAmount')
            ->setCurrency('EUR')
            ->setStoredAsCents(false);
        $subscripptionType = TextField::new('subscripptionType');
        $subscriptionPaidAt = DateField::new('subscriptionPaidAt');
        $insuranceStatus = TextField::new('insuranceStatus', 'Attestation')
            ->setTemplatePath('admin/field/property_insurance_status.html.twig')
            ->setSortable(false);
        $insuranceSentAt = DateField::new('insuranceSentAt', 'Attestation envoyée le');

        $age = NumberField::new('member.age');
        $id = IntegerField::new('id', 'ID');

        if (Crud::PAGE_INDEX === $pageName) {
            return [$member, $age, $sections, $subscripptionType, $subscriptionAmount, $subscriptionPaidAt, $insuranceStatus];
        } elseif (Crud::PAGE_DETAIL === $pageName) {
            return [$id, $startDate, $endDate, $subscriptionAmount, $subscriptionPaidAt, $insuranceStatus, $clubYear, $member, $sections];
        } elseif (Crud::PAGE_NEW === $pageName) {
            return [$clubYear, $member, $sections, $startDate, $endDate, $subscriptionAmount, $subscriptionPaidAt];
        } elseif (Crud::PAGE_EDIT === $pageName) {
            return [$clubYear, $member, $sections, $startDate, $endDate, $subscriptionAmount, $subscriptionPaidAt, $insuranceSentAt];
        }
    }

    public function createIndexQueryBuilder(
        SearchDto $searchDto,
        EntityDto $entityDto,
        FieldCollection $fields,
        FilterCollection $filters): \Doctrine\ORM\QueryBuilder
    {
        $clubYear = $this->entityManager->getRepository(ClubYear::class)->findCurrentYear();

        return $this->container
            ->get(EntityRepository::class)
            ->createQueryBuilder($searchDto, $entityDto, $fields, $filters)
            ->leftJoin('entity.member', 'member')
            ->andWhere('entity.clubYear = :clubYear')
            ->setParameter('clubYear', $clubYear)
            ->addOrderBy('member.birthdate', 'DESC');
    }

    #[AdminRoute(path: '/export', name: 'export')]
    public function export(Request $request)
    {
        $context = $request->attributes->get(EA::CONTEXT_REQUEST_ATTRIBUTE);
        $fields = new FieldCollection($this->configureFields(Crud::PAGE_INDEX));
        $filters = $this->container->get(FilterFactory::class)->create(
            $context->getCrud()->getFiltersConfig(),
            $fields,
            $context->getEntity()
        );
        $members = $this->createIndexQueryBuilder($context->getSearch(), $context->getEntity(), $fields, $filters)
            ->getQuery()
            ->getResult();

        $data = [];
        foreach ($members as $member) {
            /** @var MemberShip $member */
            $data[] = $member->getExportData();
        }

        return $this->csvService->export($data, 'export_members_'.date_create()->format('d-m-y').'.csv');
    }

    #[AdminRoute(path: '/download-insurance', name: 'generateInsuranceDocument')]
    public function generateInsuranceDocument(AdminContext $context): Response
    {
        $memberShip = $context->getEntity()->getInstance();
        try {
            ['filename' => $filename, 'content' => $content] = $this->insuranceCertificateMailer->render($memberShip);
        } catch (\DomainException $e) {
            $this->addFlash('warning', 'Attestation indisponible : '.lcfirst($e->getMessage()).'.');

            return $this->redirect($this->indexUrl());
        }

        return new Response($content, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename, (new AsciiSlugger())->slug(pathinfo($filename, PATHINFO_FILENAME)) . '.pdf'),
        ]);
    }

    #[AdminRoute(path: '/send-insurance', name: 'sendInsurance', options: ['methods' => ['POST']])]
    public function sendInsurance(AdminContext $context): Response
    {
        return $this->sendOne($context->getEntity()->getInstance(), false);
    }

    #[AdminRoute(path: '/resend-insurance', name: 'resendInsurance', options: ['methods' => ['POST']])]
    public function resendInsurance(AdminContext $context): Response
    {
        return $this->sendOne($context->getEntity()->getInstance(), true);
    }

    #[AdminRoute(path: '/send-insurance-batch', name: 'sendInsuranceBatch', options: ['methods' => ['POST']])]
    public function sendInsuranceBatch(BatchActionDto $batchActionDto, Request $request): Response
    {
        $sent = [];
        $skipped = [];
        foreach ($batchActionDto->getEntityIds() as $id) {
            /** @var MemberShip|null $memberShip */
            $memberShip = $this->entityManager->find(MemberShip::class, $id);
            if (null === $memberShip) {
                continue;
            }
            $name = (string) $memberShip->getMember();
            try {
                // Jamais de renvoi en masse : une attestation déjà envoyée est ignorée
                $this->insuranceCertificateMailer->send($memberShip, false);
                $sent[] = $name;
            } catch (\DomainException $e) {
                $skipped[] = sprintf('%s (%s)', $name, lcfirst($e->getMessage()));
            } catch (\Throwable $e) {
                $skipped[] = sprintf('%s (erreur d\'envoi : %s)', $name, $e->getMessage());
            }
        }

        if ($sent) {
            $this->addFlash('success', sprintf('%d attestation(s) envoyée(s) : %s.', count($sent), implode(', ', $sent)));
        }
        if ($skipped) {
            $this->addFlash('warning', sprintf('%d ignorée(s) : %s.', count($skipped), implode(' ; ', $skipped)));
        }

        return $this->redirect($request->headers->get('referer') ?: $this->indexUrl());
    }

    private function sendOne(MemberShip $memberShip, bool $force): Response
    {
        try {
            $this->insuranceCertificateMailer->send($memberShip, $force);
            $this->addFlash('success', sprintf('Attestation envoyée à %s (%s).', $memberShip->getMember(), $memberShip->getMember()->getEmail()));
        } catch (\DomainException $e) {
            $this->addFlash('warning', sprintf('Attestation non envoyée pour %s : %s.', $memberShip->getMember(), lcfirst($e->getMessage())));
        } catch (\Throwable $e) {
            $this->addFlash('danger', sprintf('Erreur lors de l\'envoi à %s : %s', $memberShip->getMember(), $e->getMessage()));
        }

        return $this->redirect($this->indexUrl());
    }

    private function indexUrl(): string
    {
        return $this->adminUrlGenerator
            ->unsetAll()
            ->setController(self::class)
            ->setAction(Crud::PAGE_INDEX)
            ->generateUrl();
    }
}
