<?php

declare(strict_types=1);

return [
    'menu_parent' => 'Destek',
    'menu'        => 'Talepler',
    'member_menu' => 'Destek talepleri',

    'back_list'           => 'Listeye dön',
    'conversation'        => 'Mesajlar',
    'staff'               => 'Yetkili',
    'you_member'          => 'Siz',
    'reply_as_staff'      => 'Yetkili olarak yanıtla',
    'message_placeholder' => 'Yanıtınızı yazın…',
    'send_reply'          => 'Yanıtı gönder',
    'ticket_settings'     => 'Talep',
    'priority'            => 'Öncelik',
    'assigned_to'         => 'Atanan',
    'unassigned'          => 'Atanmadı',
    'customer'            => 'Müşteri',
    'member'              => 'Üye',
    'ticket_number'       => 'Talep no',
    'subject'             => 'Konu',
    'last_activity'       => 'Son işlem',
    'related_product'     => 'İlgili ürün / lisans',
    'related_product_optional' => 'İlgili ürün veya lisans (isteğe bağlı)',
    'no_license_selected' => '— Belirli bir lisansla ilişkilendirme —',
    'attachments'         => 'Ekler',
    'attachments_empty'   => 'Bu talebe henüz dosya eklenmemiş.',
    'attachments_empty_hint' => 'Müşteri talep açarken dosya yüklemişse, dosyalar mesajların üstündeki bu kutuda listelenir.',
    'attachments_optional' => 'Dosya ekleri (isteğe bağlı)',
    'attachments_help'    => 'En fazla 5 dosya: JPG, PNG, GIF, WebP, PDF veya ZIP. Dosya başına en fazla 10 MB.',
    'attachments_reply_help' => 'Yanıt verirken isteğe bağlı. Talep açarken geçerli olan tür ve boyut sınırları geçerlidir.',
    'attachments_upload_hint' => 'Dosyalar Botble medya (RvMedia) ile hemen yüklenir; her dosyanın yanında onay işareti görünür, ardından formu gönderin.',
    'attachments_max' => 'Her mesajda en fazla 5 dosya ekleyebilirsiniz.',
    'invalid_attachment_media' => 'Seçilen dosyalardan biri geçersiz veya hesabınıza ait değil.',
    'attachments_disabled' => 'Destek talebi ayarlarında dosya ekleri kapalı.',
    'upload_failed' => 'Dosya yüklenemedi. Başka bir dosya deneyin veya boyutu kontrol edin (en fazla 10 MB).',
    'license_context_unavailable' => 'Lisans seçimi kullanılamıyor.',
    'invalid_license_choice' => 'Seçilen lisans geçersiz.',

    'view_reply_action' => 'Görüntüle / yanıtla',

    'filter_status' => 'Talep durumu',
    'filter_all'    => 'Tümü',

    'notif_new_title'   => 'Yeni destek talebi',
    'notif_reply_title' => 'Müşteri yanıt verdi — :number',
    'notif_view'        => 'Talebi aç',

    'list_title'    => 'Destek taleplerim',
    'create_title'  => 'Yeni talep',
    'create_button' => 'Yeni talep aç',
    'no_tickets'    => 'Henüz talebiniz yok.',
    'detail_title'  => 'Talep',

    'created_success' => 'Talebiniz oluşturuldu.',
    'reply_sent'      => 'Yanıtınız gönderildi.',
    'closed_no_reply' => 'Bu talep kapatılmış veya çözülmüş; yanıt veremezsiniz.',

    'statuses' => [
        'open'        => 'Açık',
        'pending'     => 'Beklemede',
        'in_progress' => 'İşlemde',
        'resolved'    => 'Çözüldü',
        'closed'      => 'Kapatıldı',
    ],

    'priorities' => [
        'low'    => 'Düşük',
        'normal' => 'Normal',
        'high'   => 'Yüksek',
        'urgent' => 'Acil',
    ],
];
