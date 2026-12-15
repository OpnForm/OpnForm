@component('mail::message', [
'noBranding' => $noBranding,
'emailAppearance' => $emailAppearance ?? [],
])

@include('mail::form-content')

@foreach($pdfLinks as $pdf)
<p>@include('mail::file-link', ['url' => $pdf['url'], 'label' => 'Download '.$pdf['name']]) (link valid for 24 hours)</p>
@endforeach

@if(($integrationData->link_edit_submission ?? false) && $form->editable_submissions)
@component('mail::button', ['url' => $form->share_url.'?submission_id='.$submission_id])
{{($form->editable_submissions_button_text ?? 'Edit submission')}}
@endcomponent
@endif

@if($integrationData->include_submission_data)
@foreach($fields as $field)
@if(isset($field['value']))
<div style="white-space: pre-wrap; border-top: 1px solid #9ca3af; padding-top: 12px; margin-top: 12px;">
    <b>{{$field['name']}}</b>
    @if(!empty($field['email_data']))
        @foreach($field['email_data'] as $file)
        <div style="margin-top: 8px;">
            @if(!empty($file['inline_cid']))
            <a href="{{$file['signed_url']}}" style="text-decoration: none;">
                <img
                    src="cid:{{$file['inline_cid']}}"
                    alt="{{$file['label']}}"
                    style="display: block; max-width: 100%; height: auto; border: 0; border-radius: 6px;"
                >
            </a>
            @endif
            @if(!empty($file['unavailable']))
                {{ $file['label'] }} (file unavailable)
            @else
                @include('mail::file-link', ['url' => $file['signed_url'], 'label' => ($file['is_image'] ? '🖼️ ' : '📎 ').$file['label']])
            @endif
        </div>
        @endforeach
    @elseif(!empty($field['value_is_html']))
    {!! $field['value'] !!}
    @else
    {{ is_array($field['value']) ? implode(',', $field['value']) : $field['value'] }}
    @endif
</div>
@endif
@endforeach
@endif

@endcomponent
