<?php

declare(strict_types=1);

foreach ([
    'BREADCRUMB' => 'مسار التنقل',
    'CONTROL_PANEL' => 'لوحة التحكم',
    'SEARCH' => 'بحث',
    'MODULE_PAGES' => 'صفحات الوحدة',
    'MORE' => 'المزيد',
    'SEARCH_ADMIN' => 'البحث في الإدارة',
    'SEARCH_SCOPE' => 'ابحث في الصفحات والعناصر والإعدادات',
    'CLOSE' => 'إغلاق',
    'NEEDS_ATTENTION' => 'يحتاج إلى متابعة',
    'CAUGHT_UP' => 'لا توجد عناصر تحتاج إلى متابعة.',
    'KEY_NUMBERS' => 'أهم الأرقام',
    'RECENT_ACTIVITY' => 'النشاط الأخير',
    'NO_ACTIVITY' => 'لا يوجد نشاط حديث.',
    'HEALTH' => 'حالة النظام',
    'ALL_PAGES' => 'كل الصفحات',
    'LOOK' => 'مظهر الإدارة',
    'LOOK_DESC' => 'يعرض المظهر الحديث مساحة عمل الوحدة. ويعرض المظهر التقليدي واجهة إدارة XOOPS القياسية.',
    'LOOK_ALL' => 'استخدم هذا المظهر لكل الوحدات',
    'LOOK_MODULES' => 'الوحدات التي تدعم اختيار مظهر الإدارة',
    'MODERN' => 'حديث',
    'CLASSIC' => 'تقليدي',
    'SHORTCUTS' => 'اختصارات لوحة المفاتيح في القوائم',
    'SHORTCUTS_DESC' => 'فعّل اختصارات المفتاح الواحد عندما يكون التركيز على صف في القائمة. يفتح Ctrl+K البحث إذا لم يعالجه المحرر.',
    'SAVED' => 'تم حفظ مظهر الإدارة في %1$d من أصل %2$d وحدة.',
    'CONFIRM' => 'تأكيد التغيير',
    'SAVED_VIEWS' => 'طرق العرض المحفوظة',
    'APPLY' => 'تطبيق',
    'SELECTED' => 'عدد العناصر المحددة: %s',
    'ACTION' => 'إجراء',
    'CHOOSE_ACTION' => 'اختر إجراءً',
    'REVIEW' => 'مراجعة',
    'CLEAR_SELECTION' => 'إلغاء التحديد',
    'SELECT_VISIBLE' => 'تحديد الصفوف الظاهرة',
    'ACTIONS' => 'الإجراءات',
    'SELECT_ROW' => 'تحديد %s',
    'ROW_ACTIONS' => 'إجراءات %s',
    'ACTION_FOR_ROW' => '%1$s: %2$s',
    'UNAVAILABLE' => 'هذا الإجراء غير متاح لهذا السجل.',
    'NO_RECORDS' => 'لا توجد سجلات مطابقة.',
    'SEARCHING' => 'جارٍ البحث…',
    'NO_MATCHES' => 'لا توجد نتائج مطابقة.',
    'SEARCH_UNAVAILABLE' => 'البحث غير متاح.',
    'ACTION_UNAVAILABLE' => 'الإجراء %s غير متاح.',
    'NO_CHANGES' => 'لا توجد تغييرات غير محفوظة',
    'UNSAVED_CHANGES' => 'تغييرات غير محفوظة',
    'SAVE' => 'حفظ',
    'SHORTCUT_HELP_TITLE' => 'اختصارات لوحة المفاتيح',
    'SHORTCUT_HELP' => 'اضغط J أو K للتنقل بين الصفوف، واضغط X لتحديد صف. تظهر مفاتيح الإجراءات المتاحة في تلميحاتها. يفتح Ctrl+K البحث إذا لم يعالجه المحرر.',
] as $key => $label) {
    $name = '_AM_MODULETOOLS_ADMIN_' . $key;
    if (!defined($name)) {
        define($name, $label);
    }
}
