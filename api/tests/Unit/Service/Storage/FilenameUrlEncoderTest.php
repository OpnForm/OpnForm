<?php

uses(\Tests\TestCase::class);

use App\Service\Storage\FilenameUrlEncoder;

describe('FilenameUrlEncoder', function (): void {
    describe('encode', function (): void {
        it('encodes a simple filename', function (): void {
            $filename = 'document.pdf';
            $encoded = FilenameUrlEncoder::encode($filename);

            // Verify it's URL-safe (only contains alphanumeric, dash, underscore)
            expect($encoded)->toMatch('/^[A-Za-z0-9_-]+$/');
            // Verify it can be decoded back
            expect(FilenameUrlEncoder::decode($encoded))->toBe($filename);
        });

        it('encodes filename with parentheses', function (): void {
            $filename = 'image-(1)_abc-def-ghi.jpg';
            $encoded = FilenameUrlEncoder::encode($filename);

            expect($encoded)->toMatch('/^[A-Za-z0-9_-]+$/');
            expect(FilenameUrlEncoder::decode($encoded))->toBe($filename);
        });

        it('encodes filename with apostrophe', function (): void {
            $filename = "John's-document_uuid.pdf";
            $encoded = FilenameUrlEncoder::encode($filename);

            expect($encoded)->toMatch('/^[A-Za-z0-9_-]+$/');
            expect(FilenameUrlEncoder::decode($encoded))->toBe($filename);
        });

        it('encodes filename with multiple special characters', function (): void {
            $filename = "Report-(Q1)---John's-copy_uuid.pdf";
            $encoded = FilenameUrlEncoder::encode($filename);

            expect($encoded)->toMatch('/^[A-Za-z0-9_-]+$/');
            expect(FilenameUrlEncoder::decode($encoded))->toBe($filename);
        });

        it('encodes filename with exclamation mark', function (): void {
            $filename = 'Important!-document_uuid.pdf';
            $encoded = FilenameUrlEncoder::encode($filename);

            expect($encoded)->toMatch('/^[A-Za-z0-9_-]+$/');
            expect(FilenameUrlEncoder::decode($encoded))->toBe($filename);
        });

        it('encodes filename with asterisk', function (): void {
            $filename = 'star*file_uuid.pdf';
            $encoded = FilenameUrlEncoder::encode($filename);

            expect($encoded)->toMatch('/^[A-Za-z0-9_-]+$/');
            expect(FilenameUrlEncoder::decode($encoded))->toBe($filename);
        });

        it('encodes filename with unicode characters', function (): void {
            $filename = 'файл_document_uuid.pdf';
            $encoded = FilenameUrlEncoder::encode($filename);

            expect($encoded)->toMatch('/^[A-Za-z0-9_-]+$/');
            expect(FilenameUrlEncoder::decode($encoded))->toBe($filename);
        });

        it('encodes filename with spaces', function (): void {
            $filename = 'my file with spaces_uuid.pdf';
            $encoded = FilenameUrlEncoder::encode($filename);

            expect($encoded)->toMatch('/^[A-Za-z0-9_-]+$/');
            expect(FilenameUrlEncoder::decode($encoded))->toBe($filename);
        });
    });

    describe('decode', function (): void {
        it('decodes a valid base64url string', function (): void {
            $original = 'image-(1)_abc-def-ghi.jpg';
            $encoded = FilenameUrlEncoder::encode($original);

            expect(FilenameUrlEncoder::decode($encoded))->toBe($original);
        });

        it('returns original string if decoding fails', function (): void {
            // Invalid base64 that would produce invalid UTF-8
            $invalid = 'not-valid-base64!!!';

            // Should return the original string for backward compatibility
            $result = FilenameUrlEncoder::decode($invalid);
            expect($result)->toBe($invalid);
        });

        it('handles empty string', function (): void {
            $encoded = FilenameUrlEncoder::encode('');
            expect(FilenameUrlEncoder::decode($encoded))->toBe('');
        });
    });

    describe('roundtrip', function (): void {
        it('handles various S3-safe filenames correctly', function (): void {
            $testCases = [
                'simple.pdf',
                'file_uuid.jpg',
                'image-(1)_abc-def.png',
                "John's-file_uuid.pdf",
                'Important!_uuid.txt',
                'star*file_uuid.doc',
                'mixed-(chars)_uuid.pdf',
                'unicode_файл_uuid.pdf',
                'spaces in name_uuid.pdf',
            ];

            foreach ($testCases as $filename) {
                $encoded = FilenameUrlEncoder::encode($filename);
                $decoded = FilenameUrlEncoder::decode($encoded);

                expect($decoded)->toBe($filename, "Failed for filename: {$filename}");
                expect($encoded)->toMatch('/^[A-Za-z0-9_-]+$/', "Encoded value contains unsafe chars: {$encoded}");
            }
        });
    });

    describe('isEncoded', function (): void {
        it('detects encoded upload filenames', function (): void {
            $filename = 'my (file)_550e8400-e29b-41d4-a716-446655440000.png';
            $encoded = FilenameUrlEncoder::encode($filename);

            expect(FilenameUrlEncoder::isEncoded($encoded))->toBeTrue();
        });

        it('does not treat unsplash photo ids as encoded filenames', function (): void {
            expect(FilenameUrlEncoder::isEncoded('photo-1779638715091-90c701d94efd'))->toBeFalse();
        });

        it('does not treat plain upload filenames as encoded filenames', function (): void {
            expect(FilenameUrlEncoder::isEncoded('avatar-test.png'))->toBeFalse();
        });

        it('detects encoded filenames with exclamation marks', function (): void {
            $filename = 'Important!-document_uuid.pdf';
            $encoded = FilenameUrlEncoder::encode($filename);

            expect(FilenameUrlEncoder::isEncoded($encoded))->toBeTrue();
        });

        it('detects encoded filenames with asterisks', function (): void {
            $filename = 'star*file_uuid.pdf';
            $encoded = FilenameUrlEncoder::encode($filename);

            expect(FilenameUrlEncoder::isEncoded($encoded))->toBeTrue();
        });
    });
});
