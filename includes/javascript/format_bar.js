

function render_format_bar(id = 'html_content', height = 400, bar_type = 'basic') {
    /**
     * ClassName : 'sun-eidtor'
     */
    // ID or DOM object

    let advanced = [
        'undo', 'redo',
        'font', 'fontSize', 
        'blockStyle',
        'paragraphStyle', 'blockquote',
        'bold', 'underline', 'italic', 'strike', 'subscript', 'superscript',
        'fontColor', 'backgroundColor',
        'textStyle',
        'removeFormat',
        'outdent', 'indent',
        'align', 
        'hr',
        'list', 'lineHeight',
        'table', 'link', 'image',
        'fullScreen', 'showBlocks', 'codeView',
        'preview', 'print'
    ];

    let operator = [
        'font', 'fontSize', 
        'blockStyle',
        'blockquote',
        'bold', 'underline', 'italic', 'strike',
        'fontColor', 'backgroundColor',
        'removeFormat',
        'outdent', 'indent',
        'align', 
        'hr',
        'list', 'lineHeight',
        'table', 
    ];

    let basic = [
        'font', 'fontSize', 'blockStyle',
        'blockquote',
        'bold', 'underline', 'italic', 'strike',
        'fontColor', 'backgroundColor', 'removeFormat'
    ];


    switch (bar_type) {
        case 'advanced':
            bar_type = advanced;
            break;
        case 'operator':
            bar_type = operator;
            break;
        default:
            bar_type = basic;
    }


    const editor = SUNEDITOR.create((document.getElementById(id) || id), {
        // All of the plugins are loaded in the "window.SUNEDITOR" object in dist/suneditor.min.js file
        // Insert options
        plugins: SUNEDITOR.plugins,
        v2Migration: true,
        toolbarContainer : '#toolbar_container',
        "lang": SUNEDITOR_LANG.pt_br,
        height: height,
        width: "100%",
        buttonList: [
            bar_type
        ]
    })

    return editor;
}


function displayContent(id = 'display_description') {


    const editorDisplay = SUNEDITOR.create((document.getElementById(id) || id), {
        // toolbarContainer : '#toolbar_container',
        height: "auto",
        width: "100%",
        resizingBar: false,
        toolbar_hide: true,
        buttonList: []
    })

    // editorDisplay.toolbar.hide();
    // editorDisplay.disable();

    return editorDisplay;
}


/* 

// HTML: <div id="editor"></div> or <textarea id="editor"></textarea>
suneditor.create(document.querySelector('#editor'), {
	// options
});
*/