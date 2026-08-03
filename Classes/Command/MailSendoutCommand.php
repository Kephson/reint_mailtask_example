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
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Mail\MailMessage;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\DebugUtility;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\CMS\Extbase\Persistence\Exception\IllegalObjectTypeException;
use TYPO3\CMS\Extbase\Persistence\Exception\InvalidQueryException;
use TYPO3\CMS\Extbase\Persistence\Exception\UnknownObjectException;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

class MailSendoutCommand extends Command
{

    /**
     * array for default options
     * @var array
     */
    protected array $defaultConfig = [
        'extKey' => 'reint_mailtask_example',
        'lFilePath' => 'LLL:EXT:reint_mailtask_example/Resources/Private/Language/locallang.xlf:',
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
        $receiver_email = $input->getArgument('receiver-email');
        $receiver_name = $input->getArgument('receiver-name');
        $sender_email = $input->getArgument('sender-email');
        $sender_name = $input->getArgument('sender-name');
        $io = new SymfonyStyle($input, $output);
        try {
            $this->runTask($io, $link, $linkLang, $transLang, $receiver_email, $receiver_name, $sender_email, $sender_name);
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
    public function runTask(SymfonyStyle $io, string $link, int $linkLang, string $transLang, string $receiver_email, string $receiver_name, string $sender_email, string $sender_name): bool
    {
        $this->defaultConfig['link'] = $link;
        $this->defaultConfig['linkLang'] = $linkLang;
        $this->defaultConfig['transLanguage'] = $transLang;
        $receiver = [$receiver_email => $receiver_name];
        $sender = [$sender_email => $sender_name];

        $subject = LocalizationUtility::translate($this->defaultConfig['lFilePath'] . 'subject', $this->defaultConfig['extKey'], null, $transLang);
        $body = $this->renderMailContent($transLang);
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
    protected function renderMailContent(string $transLang = 'en', string $templateName = 'Example'): string
    {
        $templatePathAndFilename = ExtensionManagementUtility::extPath(
                $this->defaultConfig['extKey']
            ) . 'Resources/Private/Templates/Mail/' . $templateName . '.html';
        $siteFinder = GeneralUtility::makeInstance(SiteFinder::class);
        $site = $siteFinder->getSiteByPageId(1);
        $request = (new ServerRequest())
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('site', $site);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $viewFactory = GeneralUtility::makeInstance(ViewFactoryInterface::class);
        $viewFactoryData = new ViewFactoryData(
            templateRootPaths: [10 => ExtensionManagementUtility::extPath($this->defaultConfig['extKey']) . 'Resources/Private/Templates/Mail/'],
            partialRootPaths: [10 => ExtensionManagementUtility::extPath($this->defaultConfig['extKey']) . 'Resources/Private/Partials/'],
            layoutRootPaths: [10 => ExtensionManagementUtility::extPath($this->defaultConfig['extKey']) . 'Resources/Private/Layouts/'],
            templatePathAndFilename: $templatePathAndFilename,
            request: $request
        );
        /** @var ViewInterface $view */
        $view = $viewFactory->create($viewFactoryData);
        $view->assignMultiple([
            'config' => $this->defaultConfig,
            'languageKey' => $transLang,
        ]);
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
