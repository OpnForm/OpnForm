<?php

namespace Tests\TestHelpers;

use App\Events\Forms\FormSubmitted;
use App\Events\Models\FormIntegrationsEventCreated;
use App\Integrations\Handlers\EmailIntegration;
use App\Models\Forms\Form;
use App\Models\Integration\FormIntegration;
use App\Models\Integration\FormIntegrationsEvent;
use App\Models\PdfTemplate;
use App\Service\Storage\FileUploadPathService;
use Aws\Exception\AwsException;
use Aws\Result;
use Aws\Ses\SesClient;
use GuzzleHttp\Promise\Create;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Transport\SesTransport;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;
use Symfony\Component\Mime\Email;

trait SendsFormEmails
{
    protected Form $form;
    protected string $photo;
    protected string $jpeg;
    protected array $requests = [];
    protected array $responses = [];
    protected array $sesConfig = [
        'version' => 'latest',
        'region' => 'eu-west-2',
        'credentials' => ['key' => 'local', 'secret' => 'local'],
        'retries' => 0, // Count application attempts independently of the SDK's retries.
    ];
    private string $previousMemoryLimit;

    protected function setUpSendsFormEmails(): void
    {
        Storage::fake('local');
        Storage::fake('local-notifications', config('filesystems.disks.local-notifications'));
        $user = $this->actingAsProUser();
        $this->form = $this->createForm($user, $this->createUserWorkspace($user), [
            'properties' => [
                ['id' => 'photos', 'name' => 'Photos', 'type' => 'files', 'required' => false],
            ],
        ]);
        $this->photo = 'photo_'.Str::uuid().'.jpg';
        ob_start();
        imagejpeg(imagecreatetruecolor(400, 300));
        $this->jpeg = ob_get_clean();
        Storage::put(FileUploadPathService::getFileUploadPath($this->form->id, $this->photo), $this->jpeg);

        Event::forget(MessageSending::class);
        Event::fake([FormIntegrationsEventCreated::class]);

        $this->fakeSes();
        // Give each test the same free space even in a busy parallel worker.
        $this->previousMemoryLimit = MemoryHeadroom::set(64);
    }

    protected function tearDownSendsFormEmails(): void
    {
        $this->requests = [];
        MemoryHeadroom::restore($this->previousMemoryLimit);
    }

    protected function deliver(array $settings = [], array $data = []): FormIntegrationsEvent
    {
        return $this->prepareDelivery($settings, $data)->run();
    }

    protected function prepareDelivery(array $settings, array $data = []): EmailIntegration
    {
        $integration = FormIntegration::createQuietly([
            'form_id' => $this->form->id, 'integration_id' => 'email', 'status' => 'active',
            'data' => $settings + [
                'send_to' => 'first@example.com', 'sender_name' => 'Test', 'subject' => 'New submission',
                'email_content' => 'Photos attached below', 'include_submission_data' => true, 'embed_uploaded_images' => true,
            ],
        ]);
        $event = new FormSubmitted($this->form, $data + ['photos' => [$this->photo]]);
        return new EmailIntegration($event, $integration, []);
    }

    /** Capture the actual MIME parts after Laravel has applied all callbacks. */
    protected function deliveredMessage(array $settings, array $data): Email
    {
        $messages = [];
        Event::listen(MessageSending::class, static function (MessageSending $event) use (&$messages): void {
            $messages[] = $event->message;
        });
        expect($this->deliver($settings, $data)->status)->toBe('accepted')
            ->and($messages)->toHaveCount(1);

        return $messages[0];
    }

    protected function uploadPng(string $label, ?int $bytes = null): string
    {
        $name = $label.'_'.Str::uuid().'.png';
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC',
            true
        );
        $this->putSizedFile(FileUploadPathService::getFileUploadPath($this->form->id, $name), $bytes ?? strlen($png), $png);
        return $name;
    }

    // Grow files on the fake disk without allocating the whole fixture in the test worker.
    protected function putSizedFile(string $path, int $size, string $prefix): void
    {
        Storage::put($path, $prefix);
        $file = fopen(Storage::path($path), 'r+');
        ftruncate($file, $size);
        fclose($file);
    }

    protected function pdfTemplate(string $field): PdfTemplate
    {
        $source = new Fpdi();
        $source->AddPage();
        $content = $source->Output('S');
        Storage::put('pdf-templates/report.pdf', $content);

        return PdfTemplate::create([
            'form_id' => $this->form->id, 'name' => 'Report', 'filename' => 'report.pdf', 'original_filename' => 'report.pdf',
            'file_path' => 'pdf-templates/report.pdf', 'file_size' => strlen($content), 'page_count' => 1,
            'page_manifest' => [['id' => 'first', 'type' => 'source', 'source_page' => 1]],
            'zone_mappings' => [[
                'page_id' => 'first', 'field_id' => $field, 'x' => 10, 'y' => 10, 'width' => 50, 'height' => 50,
            ]],
        ]);
    }

    private function fakeSes(): void
    {
        $ses = new SesClient($this->sesConfig + [
            'handler' => function ($command): \GuzzleHttp\Promise\PromiseInterface {
                $this->requests[] = (string) $command['RawMessage']['Data'];
                $error = array_shift($this->responses);
                if ($error) {
                    return Create::rejectionFor(new AwsException('private diagnostic', $command, $error));
                }
                return Create::promiseFor(new Result(['MessageId' => 'accepted-'.count($this->requests)]));
            },
        ]);
        config(['mail.default' => 'ses']);
        Mail::extend('ses', fn (): SesTransport => new SesTransport($ses));
        Mail::purge('ses');
    }
}
