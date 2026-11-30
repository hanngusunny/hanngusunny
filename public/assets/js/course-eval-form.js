(() => {
  const form = document.querySelector('.course-eval-form');
  if (!form) return;

  const tinymceBaseUrl = document.body.dataset.tinymceBase || '/assets/tinymce';

  const notifyEditorChange = (editor) => {
    const plain = editor ? (editor.getContent({ format: 'text' }) || '').trim() : '';
    document.dispatchEvent(new CustomEvent('sn-te-editor-change', {
      detail: { length: plain.length, isDirty: Boolean(editor && editor.isDirty()) },
    }));
  };

  if (typeof tinymce !== 'undefined') {
    tinymce.init({
      base_url: tinymceBaseUrl,
      suffix: '.min',
      language: 'vi',
      language_url: tinymceBaseUrl + '/langs/vi.js',
      selector: '.js-course-eval-editor',
      height: 280,
      min_height: 200,
      menubar: false,
      plugins: 'lists link autoresize code',
      toolbar:
        'undo redo | blocks | bold italic underline | alignleft aligncenter alignright | bullist numlist | link | removeformat | code',
      block_formats: 'Đoạn văn=p; Tiêu đề 2=h2; Tiêu đề 3=h3',
      content_style:
        "body{font-family:'Nunito','Inter Tight',ui-sans-serif,system-ui,sans-serif;font-size:15px;line-height:1.65;color:#1f2937}",
      branding: false,
      promotion: false,
      statusbar: true,
      resize: true,
      setup: (editor) => {
        editor.on('input change keyup undo redo', () => notifyEditorChange(editor));
      },
    });
  }

  form.addEventListener('submit', () => {
    if (typeof tinymce !== 'undefined') {
      tinymce.triggerSave();
    }
  });
})();
