<?php

namespace Tualo\Office\VoteManagerApplication\Routes;

use Tualo\Office\Basic\Route as BasicRoute;
use Tualo\Office\Basic\TualoApplication as App;
use Tualo\Office\Basic\Scopes\BasicScope;
use Tualo\Office\Basic\RouteSecurityHelper;
use DirectoryTree\ImapEngine\Mailbox;
use Tualo\Office\MailInbox\Imap\ImapInbox;
use Tualo\Office\MailInbox\InboxInterface;

class Inbox extends \Tualo\Office\Basic\RouteWrapper
{
    public static function scope(): string
    {
        return BasicScope::identifier();
    }
    public static function register()
    {
        BasicRoute::add('/votemanager-application/imap', function ($matches) {


            App::contenttype('application/json');
            App::result('success', false);
            try {
                $db = App::get('session')->getDB();

                $sql = 'select * from mail_config where id=\'default\'';
                $result = $db->query($sql);
                $config = $result->fetch_assoc();
                $imapHost = $config['smtphost'];
                $imapUsername = $config['smtp_username'];
                $imapPassword = $config['smtp_password'];

                $mailbox = new Mailbox([
                    'host' => $imapHost,
                    'port' => 993,
                    'encryption' => 'ssl',
                    'validate_cert' => true,
                    'username' => $imapUsername,
                    'password' => $imapPassword,
                ]);

                /** @var InboxInterface $inbox */
                $inbox = new ImapInbox($mailbox);
                try {
                    $messages = $inbox->listMessages();

                    if ($messages !== []) {
                        $content = $inbox->readMessage($messages[0]->id);
                    }
                    App::result('messages', $messages);
                } finally {
                    $mailbox->disconnect();
                }

                App::result('success', true);
            } catch (\Exception $e) {
                App::result('success', false);
                App::result('msg', $e->getMessage());
            }
        }, ['get'], true, [], self::scope());
    }
}
