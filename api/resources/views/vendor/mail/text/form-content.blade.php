{{-- Remove base64 editor images before Blade copies the slot into the plain text layout. --}}
{!! strip_tags($emailContent) !!}
