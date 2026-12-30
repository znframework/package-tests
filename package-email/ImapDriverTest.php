<?php namespace ZN\Email;

use ZN\Test\FakeFunctions;
use ZN\Test\InaccessibleMembers;

// The constants belong to the imap extension.
foreach( ['FT_UID' => 1, 'ST_UID' => 1, 'CP_UID' => 1, 'SE_UID' => 1] as $constant => $value )
{
    defined($constant) || define($constant, $value);
}

FakeFunctions::define('ZN\Email\Drivers', 
[
    'imap_open', 'imap_close', 'imap_mail', 'imap_fetch_overview', 'imap_fetchstructure', 'imap_headerinfo', 'imap_fetchbody', 'imap_utf8', 
    'imap_qprint', 'imap_search', 'imap_delete', 'imap_expunge', 'imap_utf7_encode', 'imap_mail_move', 'imap_createmailbox', 'imap_deletemailbox', 
    'imap_renamemailbox', 'imap_clearflag_full', 'imap_setflag_full', 'imap_last_error', 'imap_8bit', 'imap_binary', 'imap_base64'
]);

class ImapDriverTest extends \PHPUnit\Framework\TestCase
{
    use InaccessibleMembers;

    const config = 
    [
        'host'     => 'imap.example.com',
        'user'     => 'user',
        'password' => 'password',
        'port'     => 993,
        'flags'    => ['imap', 'ssl'],
        'mailbox'  => 'INBOX'
    ];

    protected $imap;

    protected function tearDown() : void
    {
        $this->imap = NULL;

        // An instance closes its connection when it is destroyed, even after the test.
        FakeFunctions::start(['imap_close' => true]);
    }

    protected function imap(array $fakes = []) : Drivers\ImapDriver
    {
        $this->imap = NULL;

        $same = function($value){ return $value; };

        FakeFunctions::start($fakes + 
        [
            'imap_open'   => 'connection', 'imap_close'       => true , 'imap_expunge' => true, 
            'imap_qprint' => $same       , 'imap_utf7_encode' => $same, 'imap_utf8'    => $same
        ]);

        // The constructor requires the imap extension.
        $this->imap = $this->withoutConstructor(Drivers\ImapDriver::class);

        return $this->invoke($this->imap, 'connection', self::config);
    }

    public function testConnection()
    {
        $this->imap();

        $this->assertSame([['{imap.example.com:993/imap/ssl}INBOX', 'user', 'password']], FakeFunctions::calls('imap_open'));

        $this->imap = NULL;

        $this->assertSame([['connection']], FakeFunctions::calls('imap_close'));
    }

    public function testEmptyHost()
    {
        $imap = $this->imap();

        $this->expectException(Exception\IMAPConnectException::class);

        $this->invoke($imap, 'connection', ['host' => ''] + self::config);
    }

    public function testSend()
    {
        $this->assertTrue($this->imap(['imap_mail' => true])->send('to@example.com', 'Subject', 'Message', 'Headers'));
        $this->assertSame([['to@example.com', 'Subject', 'Message', 'Headers']], FakeFunctions::calls('imap_mail'));
    }

    public function testMail()
    {
        $address = function($name){ return [(object) ['mailbox' => $name, 'host' => 'example.com', 'personal' => ucfirst($name)]]; };

        $mail = $this->imap
        ([
            'imap_fetch_overview' => [(object) ['msgno' => 7, 'subject' => 'Subject']],
            'imap_fetchstructure' => (object) 
            [
                'encoding' => 0,
                'parts'    => 
                [
                    (object) ['subtype' => 'ALTERNATIVE', 'encoding' => 1], 
                    (object) ['subtype' => 'PDF', 'encoding' => 3, 'dparameters' => [(object) ['value' => 'file.pdf']]]
                ]
            ],
            'imap_headerinfo'     => (object) ['from' => $address('from'), 'reply_to' => $address('reply'), 'cc' => $address('cc'), 'Date' => '2020-01-02 03:04:05'],
            'imap_fetchbody'      => function($connect, $id, $section){ return 'body' . $section; },
            'imap_8bit'           => function($body){ return '8bit:' . $body; },
            'imap_base64'         => function($body){ return 'base64:' . $body; }

        ])->mail(5);

        $this->assertSame('Subject', $mail->subject);
        $this->assertSame('8bit:body1.1', $mail->body);
        $this->assertSame([['mail' => 'from@example.com', 'name' => 'From']], $mail->from);
        $this->assertSame([['mail' => 'reply@example.com', 'name' => 'Reply']], $mail->replyTo);
        $this->assertSame([['mail' => 'cc@example.com', 'name' => 'Cc']], $mail->cc);
        $this->assertSame([], $mail->bcc);
        $this->assertSame('2020-01-02 03:04:05', $mail->date);
        $this->assertSame([['file' => 'file.pdf', 'content' => 'base64:body2']], $mail->attachments);
        $this->assertSame([['connection', 7]], FakeFunctions::calls('imap_headerinfo'));
    }

    public function testContentDecoder()
    {
        $imap = $this->imap(['imap_binary' => 'binary', 'imap_qprint' => 'qprint']);

        $this->assertSame('binary', $this->invoke($imap, 'contentDecoder', 2, 'body'));
        $this->assertSame('qprint', $this->invoke($imap, 'contentDecoder', 4, 'body'));
    }

    public function testList()
    {
        $this->assertSame([1, 2], $this->imap(['imap_search' => [1, 2]])->list('unseen'));
        $this->assertSame([['connection', 'UNSEEN', SE_UID]], FakeFunctions::calls('imap_search'));
    }

    public function testDeleteAndMove()
    {
        $imap = $this->imap(['imap_delete' => true, 'imap_mail_move' => true]);

        $this->assertTrue($imap->delete(5));
        $this->assertTrue($imap->move(5));
        $this->assertTrue($imap->move(5, 'Archive'));

        $this->assertSame([['connection', 5, 'Spam', CP_UID], ['connection', 5, 'Archive', CP_UID]], FakeFunctions::calls('imap_mail_move'));
        $this->assertSame([['Archive']], FakeFunctions::calls('imap_utf7_encode'));
        $this->assertCount(3, FakeFunctions::calls('imap_expunge'));
    }

    public function testFolders()
    {
        $imap = $this->imap(['imap_createmailbox' => true, 'imap_deletemailbox' => true, 'imap_renamemailbox' => true]);

        $this->assertTrue($imap->createFolder('A'));
        $this->assertTrue($imap->renameFolder('A', 'B'));
        $this->assertTrue($imap->deleteFolder('B'));

        $this->assertSame([['connection', '{imap.example.com}A']], FakeFunctions::calls('imap_createmailbox'));
        $this->assertSame([['connection', '{imap.example.com}A', '{imap.example.com}B']], FakeFunctions::calls('imap_renamemailbox'));
        $this->assertSame([['connection', '{imap.example.com}B']], FakeFunctions::calls('imap_deletemailbox'));
    }

    public function testChangeStatus()
    {
        $imap = $this->imap(['imap_setflag_full' => true, 'imap_clearflag_full' => true]);

        $this->assertTrue($imap->changeStatus(5, 'read'));
        $this->assertTrue($imap->changeStatus(5, 'flagged'));
        $this->assertTrue($imap->changeStatus(5, 'UNREAD'));

        $this->assertSame([['connection', 5, '\Seen', ST_UID], ['connection', 5, '\Flagged', ST_UID]], FakeFunctions::calls('imap_setflag_full'));
        $this->assertSame([['connection', 5, '\Seen', ST_UID]], FakeFunctions::calls('imap_clearflag_full'));
    }

    public function testError()
    {
        $this->assertSame('error', $this->imap(['imap_last_error' => 'error'])->error());
    }
}
