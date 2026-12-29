@include('filament.admin.resources.whatsapp-template-resource.form-styles')

@include('filament.admin.resources.whatsapp-template-resource.message-preview', [
    'resolvedBody' => $resolvedBody ?? '',
    'heading' => $heading ?? 'Template preview',
    'statusLabel' => $statusLabel ?? 'Template',
])
