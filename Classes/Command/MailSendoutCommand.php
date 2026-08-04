<?php

declare(strict_types=1);

namespace RENOLIT\ReintMailtaskExample\Command;

use Exception;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Exception as CoreException;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Mail\MailMessage;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\CMS\Extbase\Persistence\Exception\IllegalObjectTypeException;
use TYPO3\CMS\Extbase\Persistence\Exception\InvalidQueryException;
use TYPO3\CMS\Extbase\Persistence\Exception\UnknownObjectException;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use TYPO3\CMS\Core\Core\Bootstrap;

class MailSendoutCommand extends Command
{

    /**
     * array for default options
     * @var array
     */
    protected array $defaultConfig = [
        'extKey' => 'reint_mailtask_example',
        'extensionName' => 'reintMailtaskExample',
        'languageFilePath' => 'LLL:EXT:reint_mailtask_example/Resources/Private/Language/locallang.xlf:',
    ];

    /**
     * @return void
     */
    protected function configure(): void
    {
        $this
            ->setHelp('An example scheduler task with mail send out with Fluid-templates and multilanguage support.')
            ->addArgument(
                'link',
                InputArgument::REQUIRED,
                'http-link or page id'
            )
            ->addArgument(
                'trans-lang',
                InputArgument::REQUIRED,
                'Language of mail sendout and translation (ISO-2, e.g. en, de)'
            )
            ->addArgument(
                'receiver-email',
                InputArgument::REQUIRED,
                'Email address of receiver'
            )
            ->addArgument(
                'receiver-name',
                InputArgument::REQUIRED,
                'Name of receiver'
            )
            ->addArgument(
                'sender-email',
                InputArgument::REQUIRED,
                'Email address of sender'
            )
            ->addArgument(
                'sender-name',
                InputArgument::REQUIRED,
                'Name of sender'
            )
            ->addArgument(
                'rootpage-id',
                InputArgument::REQUIRED,
                'Rootpage id of site to use'
            )
            ->addArgument(
                'link-lang',
                InputArgument::OPTIONAL,
                'Language ID of link target'
            );
    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $link = $input->getArgument('link');
        $linkLang = ((int)$input->getArgument('link-lang') > 0) ? (int)$input->getArgument('link-lang') : 0;
        $transLang = $input->getArgument('trans-lang');
        $receiverEmail = $input->getArgument('receiver-email');
        $receiverName = $input->getArgument('receiver-name');
        $senderEmail = $input->getArgument('sender-email');
        $senderName = $input->getArgument('sender-name');
        $rootpageId = (int)$input->getArgument('rootpage-id');
        $io = new SymfonyStyle($input, $output);
        try {
            $this->runTask($io, $link, $linkLang, $transLang, $receiverEmail, $receiverName, $senderEmail, $senderName, $rootpageId);
        } catch (Exception) {
            return Command::FAILURE;
        }
        return Command::SUCCESS;
    }

    /**
     * @throws IllegalObjectTypeException
     * @throws InvalidQueryException
     * @throws UnknownObjectException
     * @throws CoreException
     */
    public function runTask(SymfonyStyle $io, string $link, int $linkLang, string $transLang,
                            string       $receiverEmail, string $receiverName, string $senderEmail, string $senderName,
                            int          $rootpageId): bool
    {
        $this->defaultConfig['link'] = $link;
        $this->defaultConfig['linkLang'] = $linkLang;
        $this->defaultConfig['transLanguage'] = $transLang;
        $receiver = [$receiverEmail => $receiverName];
        $sender = [$senderEmail => $senderName];

        $subject = LocalizationUtility::translate($this->defaultConfig['languageFilePath'] . 'subject', $this->defaultConfig['extensionName'], null, $transLang);
        $body = $this->renderMailContent($rootpageId);
        $mailSent = $this->sendMail($receiver, $sender, $subject, $body);

        if ($mailSent) {
            $title = 'Email sent successfully';
            $message = 'Successfully send the email with its example content.';
        } else {
            $title = 'Email not sent';
            $message = 'Could not send the email, please check the log.';
        }

        $isCli = Environment::isCli();
        if ($isCli) {
            $io->section($title);
            if ($mailSent) {
                $io->success($message);
            } else {
                $io->error($message);
            }
        } else {
            if ($mailSent) {
                $messageCode = ContextualFeedbackSeverity::OK;
            } else {
                $messageCode = ContextualFeedbackSeverity::ERROR;
            }
            /** @var $messageOut FlashMessage */
            $messageOut = GeneralUtility::makeInstance(
                FlashMessage::class,
                $message,
                $title,
                $messageCode,
                false
            );
            /* get backend message queue */
            /** @var $flashMessageService FlashMessageService */
            $flashMessageService = GeneralUtility::makeInstance(FlashMessageService::class);
            $flashMessageQueue = $flashMessageService->getMessageQueueByIdentifier();
            /* add message */
            $flashMessageQueue->enqueue($messageOut);
        }

        return $mailSent;
    }

    /**
     * renders a fluid mail template
     *
     * @throws SiteNotFoundException
     */
    protected function renderMailContent(int $rootpageId, string $templateName = 'Example'): string
    {
        $data = [
            'config' => $this->defaultConfig,
        ];
        Bootstrap::initializeBackendAuthentication();
        $templatePathAndFilename = ExtensionManagementUtility::extPath(
                $this->defaultConfig['extKey']
            ) . 'Resources/Private/Templates/Mail/' . $templateName . '.html';
        $siteFinder = GeneralUtility::makeInstance(SiteFinder::class);
        $site = $siteFinder->getSiteByPageId($rootpageId);
        $normalizedParams = new NormalizedParams(
            [
                'HTTP_HOST' => $site->getBase()->getHost(),
                'HTTPS' => $site->getBase()->getScheme() === 'https' ? 'on' : 'off',
            ],
            $systemConfiguration ?? $GLOBALS['TYPO3_CONF_VARS']['SYS'],
            '',
            ''
        );
        $request = (new ServerRequest())
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $normalizedParams)
            ->withAttribute('site', $site);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $viewFactory = GeneralUtility::makeInstance(ViewFactoryInterface::class);
        $viewFactoryData = new ViewFactoryData(
            templateRootPaths: [10 => ExtensionManagementUtility::extPath($this->defaultConfig['extKey']) . 'Resources/Private/Templates/Mail/'],
            partialRootPaths: [10 => ExtensionManagementUtility::extPath($this->defaultConfig['extKey']) . 'Resources/Private/Partials/'],
            layoutRootPaths: [10 => ExtensionManagementUtility::extPath($this->defaultConfig['extKey']) . 'Resources/Private/Layouts/'],
            templatePathAndFilename: $templatePathAndFilename
        );
        /** @var ViewInterface $view */
        $view = $viewFactory->create($viewFactoryData);
        $view->assignMultiple($data);
        return $view->render();
    }

    /**
     * sends an email
     *
     * @param array $receiver Array with receiver
     * @param array $sender Array with sender
     * @param string $subject Subject of mail
     * @param string $body Body content for mail
     * @param string $attachment Path to a file
     *
     * return bool
     */
    protected function sendMail(array $receiver = [], array $sender = [], string $subject = '', string $body = '', string $attachment = ''): bool
    {
        /** @var $mail MailMessage */
        $mail = GeneralUtility::makeInstance(MailMessage::class);

        if ($attachment !== '') {
            if (is_file($attachment)) {
                $mail->attachFromPath($attachment);
            }
        }

        if (!empty($receiver) && !empty($sender)) {
            return $mail->setFrom($sender)
                ->setTo($receiver)
                ->setSubject($subject)
                ->html($body)
                ->send();
        } else {
            return false;
        }
    }
}
