    function teamboxUploadClientError(file, rule) {
        var name = file && file.name ? file.name : '';
        var extension = name.lastIndexOf('.') !== -1 ? name.slice(name.lastIndexOf('.') + 1).toLowerCase() : '';
        if (rule.extensions.indexOf(extension) === -1) {
            return '"' + name + '" has a file type that is not allowed.';
        }
        if (rule.mimeTypes && rule.mimeTypes.length && rule.mimeTypes.indexOf(file.type) === -1) {
            return '"' + name + '" has a file type that is not allowed.';
        }
        if (file.size > rule.maxBytes) {
            return '"' + name + '" is larger than ' + rule.maxLabel + '.';
        }
        return '';
    }
    function confirmDocumentDelete(form){
        var input=form.querySelector('input[name="documentTitleForDelete"]');
        var title=input?input.value:'this document';
        return window.confirm('Are you sure you want to delete "'+title+'"?\n\nThis action cannot be undone.');
    }
    (function(){
        var open=document.getElementById('shareDocumentBtn'),modal=document.getElementById('shareModal'),close=document.getElementById('shareCloseBtn'),cancel=document.getElementById('shareCancelBtn'),search=document.getElementById('shareSearch');
        if(!open||!modal)return;
        function show(){modal.classList.add('open');search.value='';filterUsers();setTimeout(function(){search.focus();},0);}
        function hide(){modal.classList.remove('open');}
        function filterUsers(){var q=(search.value||'').toLowerCase().trim();document.querySelectorAll('#shareUserList .share-user').forEach(function(row){row.style.display=!q||row.dataset.search.indexOf(q)!==-1?'flex':'none';});}
        open.addEventListener('click',show);close.addEventListener('click',hide);cancel.addEventListener('click',hide);search.addEventListener('input',filterUsers);
        modal.addEventListener('click',function(e){if(e.target===modal)hide();});
        document.addEventListener('keydown',function(e){if(e.key==='Escape'&&modal.classList.contains('open'))hide();});
    })();
    function getEditor(){return document.getElementById('wordEditor');}
    var paginationBusy=false;
    function makeA4Page(){var w=document.createElement('div');w.className='a4-page-wrap';var pg=document.createElement('div');pg.className='word-page';pg.contentEditable='true';w.appendChild(pg);return w;}
    function updatePageNumbers(){
        getEditor().querySelectorAll('.word-page-number').forEach(function(number){number.remove();});
        var count=getEditor().querySelectorAll('.a4-page-wrap').length||1;
        var status=document.getElementById('pageCountStatus');
        if(status)status.textContent=count+(count===1?' page':' pages');
    }
    function paginateImportedDocument(){
        var editor=getEditor();
        editor.querySelectorAll('.docx-page-break').forEach(function(marker){
            var page=marker.closest('.word-page');
            if(!page)return;
            var nextPage=pageAfter(page);
            var node=marker.nextSibling;
            marker.remove();
            while(node){var following=node.nextSibling;nextPage.appendChild(node);node=following;}
        });
        var safety=0;
        while(safety++<200){
            var changed=false;
            var pages=[].slice.call(editor.querySelectorAll('.word-page'));
            pages.forEach(function(page){
                if(overflows(page)&&page.lastChild){pageAfter(page).insertBefore(page.lastChild,pageAfter(page).firstChild);changed=true;}
            });
            if(!changed)break;
        }
        updatePageNumbers();
    }
    function initialiseA4Pages(){var e=getEditor();e.querySelectorAll('.word-page-number').forEach(function(number){number.remove();});if(e.querySelector('.a4-page-wrap')){updatePageNumbers();requestAnimationFrame(function(){paginateImportedDocument();});return;}var nodes=[].slice.call(e.childNodes),w=makeA4Page(),pg=w.querySelector('.word-page');e.innerHTML='';e.appendChild(w);nodes.forEach(function(n){pg.appendChild(n);});if(!pg.childNodes.length)pg.appendChild(document.createElement('div'));paginateA4Pages();}
    function overflows(pg){return pg.scrollHeight>pg.clientHeight;}
    function pageAfter(page){
        var wrap=page.closest('.a4-page-wrap');
        var nextWrap=wrap.nextElementSibling;
        if(!nextWrap){nextWrap=makeA4Page();getEditor().appendChild(nextWrap);}
        return nextWrap.querySelector('.word-page');
    }
    function addNewBlankPage(){
        var editor=getEditor();
        var newWrap=makeA4Page();
        var newPage=newWrap.querySelector('.word-page');
        var line=document.createElement('div');
        line.appendChild(document.createElement('br'));
        newPage.appendChild(line);
        editor.appendChild(newWrap);
        updatePageNumbers();
        markChanged();
        requestAnimationFrame(function(){
            var area=document.querySelector('.page-area');
            if(area){
                var target=Math.max(0,newWrap.offsetTop-20);
                if(typeof area.scrollTo==='function')area.scrollTo({top:target,behavior:'smooth'});
                else area.scrollTop=target;
            }
            placeCaretAtStart(newPage);
        });
    }
    function placeCaretAtStart(page){
        if(!page.firstChild){var line=document.createElement('div');line.appendChild(document.createElement('br'));page.appendChild(line);}
        var selection=window.getSelection();
        var range=document.createRange();
        range.selectNodeContents(page.firstChild);
        range.collapse(true);
        selection.removeAllRanges();
        selection.addRange(range);
        page.focus();
        saveEditorSelection();
    }
    function caretNearPageBottom(page){
        var selection=window.getSelection();
        if(!selection||!selection.rangeCount)return false;
        var node=selection.anchorNode;
        var element=node&&node.nodeType===3?node.parentElement:node;
        var line=element;
        while(line&&line.parentNode!==page)line=line.parentNode;
        var pageRect=page.getBoundingClientRect();
        var style=window.getComputedStyle(page);
        var contentBottom=pageRect.bottom-(parseFloat(style.paddingBottom)||0);
        var lineHeight=parseFloat(style.lineHeight)||26;
        var rect=line&&line.getBoundingClientRect?line.getBoundingClientRect():null;
        var bottom=rect&&rect.height>0?rect.bottom:0;
        if(!bottom){
            var test=selection.getRangeAt(0).cloneRange();test.collapse(false);
            var marker=document.createElement('span');marker.textContent='\u200b';test.insertNode(marker);
            bottom=marker.getBoundingClientRect().bottom;marker.remove();
        }
        return bottom+lineHeight>=contentBottom;
    }
    function pageIsEmpty(page){
        if(!page)return true;
        var copy=page.cloneNode(true);
        copy.querySelectorAll('.photo-resize-handle').forEach(function(node){node.remove();});
        return copy.textContent.replace(/\u200b/g,'').trim()==='' && !copy.querySelector('img');
    }
    function caretAtPageStart(page){
        var selection=window.getSelection();
        if(!selection||!selection.rangeCount||!selection.isCollapsed)return false;
        var caret=selection.getRangeAt(0).cloneRange();
        var before=document.createRange();
        before.selectNodeContents(page);
        try{before.setEnd(caret.startContainer,caret.startOffset);}catch(ignore){return false;}
        return before.toString().replace(/\u200b/g,'').trim()==='' && !before.cloneContents().querySelector('img');
    }
    function placeCaretAtEnd(page){
        var selection=window.getSelection();
        var range=document.createRange();
        range.selectNodeContents(page);
        range.collapse(false);
        selection.removeAllRanges();
        selection.addRange(range);
        page.focus();
        saveEditorSelection();
    }
    function handleA4Backspace(event){
        if(event.key!=='Backspace'||event.ctrlKey||event.metaKey||event.altKey)return;
        var selection=window.getSelection();
        if(!selection||!selection.rangeCount||!selection.isCollapsed)return;
        var node=selection.anchorNode;
        var element=node&&node.nodeType===3?node.parentElement:node;
        var page=element&&element.closest?element.closest('.word-page'):null;
        if(!page||!pageIsEmpty(page)||!caretAtPageStart(page))return;
        var wrap=page.closest('.a4-page-wrap');
        var previousWrap=wrap.previousElementSibling;
        if(!previousWrap)return;
        event.preventDefault();
        var previousPage=previousWrap.querySelector('.word-page');
        wrap.remove();
        updatePageNumbers();
        placeCaretAtEnd(previousPage);
        keepCaretVisibleWithoutJump();
        markChanged();
    }

    function handleA4Enter(event){
        if(event.key!=='Enter'||event.shiftKey||event.ctrlKey||event.metaKey||event.altKey)return;
        var selection=window.getSelection();
        if(!selection||!selection.rangeCount||!selection.isCollapsed)return;
        var node=selection.anchorNode;
        var element=node&&node.nodeType===3?node.parentElement:node;
        var currentPage=element&&element.closest?element.closest('.word-page'):null;
        if(!currentPage||!caretNearPageBottom(currentPage))return;
        event.preventDefault();event.stopPropagation();
        var nextPage=pageAfter(currentPage);
        while(nextPage.firstChild){var first=nextPage.firstChild;var text=(first.textContent||'').replace(/\u200b/g,'').trim();if(text===''&&!first.querySelector('img'))nextPage.removeChild(first);else break;}
        var newLine=document.createElement('div');
        var caretNode=document.createTextNode('\u200b');
        newLine.appendChild(caretNode);nextPage.insertBefore(newLine,nextPage.firstChild);
        var range=document.createRange();range.setStart(caretNode,1);range.collapse(true);
        selection.removeAllRanges();selection.addRange(range);nextPage.focus();savedEditorRange=range.cloneRange();markChanged();
        requestAnimationFrame(function(){var area=document.querySelector('.page-area');if(!area)return;var r=newLine.getBoundingClientRect(),a=area.getBoundingClientRect();if(r.top>a.bottom-50)area.scrollTop+=r.top-(a.top+28);});
    }
    function moveActiveLineToNextPageIfNeeded(){
        var selection=window.getSelection();
        if(!selection||!selection.rangeCount)return false;
        var node=selection.anchorNode;
        var element=node&&node.nodeType===3?node.parentElement:node;
        var page=element&&element.closest?element.closest('.word-page'):null;
        if(!page||!overflows(page))return false;

        var line=element;
        while(line&&line.parentNode!==page)line=line.parentNode;
        if(!line)return false;

        var saved=selection.getRangeAt(0).cloneRange();
        var nextPage=pageAfter(page);
        while(nextPage.firstChild){
            var first=nextPage.firstChild;
            var empty=(first.textContent||'').replace(/\u200b/g,'').trim()==='';
            if(empty&&!first.querySelector?.('img'))nextPage.removeChild(first);else break;
        }
        nextPage.insertBefore(line,nextPage.firstChild);
        try{selection.removeAllRanges();selection.addRange(saved);}catch(ignore){}
        savedEditorRange=saved.cloneRange();
        keepCaretVisibleWithoutJump();
        return true;
    }
    function keepCaretVisibleWithoutJump(){
        var area=document.querySelector('.page-area');
        var selection=window.getSelection();
        if(!area||!selection||!selection.rangeCount)return;
        var range=selection.getRangeAt(0).cloneRange();
        range.collapse(false);
        var rect=range.getBoundingClientRect();
        var box=area.getBoundingClientRect();
        var margin=28;
        if(rect.bottom>box.bottom-margin)area.scrollTop+=rect.bottom-(box.bottom-margin);
        else if(rect.top<box.top+margin)area.scrollTop-=box.top+margin-rect.top;
    }
    function paginateA4Pages(preserveViewport){if(paginationBusy)return;paginationBusy=true;var pageArea=document.querySelector('.page-area');var savedScrollTop=pageArea?pageArea.scrollTop:0;var sel=window.getSelection();var savedRange=(sel&&sel.rangeCount)?sel.getRangeAt(0).cloneRange():null;var e=getEditor(),ws=[].slice.call(e.querySelectorAll('.a4-page-wrap'));for(var i=0;i<ws.length;i++){var pg=ws[i].querySelector('.word-page');while(overflows(pg)&&pg.lastChild){var nw=ws[i+1];if(!nw){nw=makeA4Page();e.appendChild(nw);ws.push(nw);}nw.querySelector('.word-page').insertBefore(pg.lastChild,nw.querySelector('.word-page').firstChild);if(!pg.lastChild)break;}}ws=[].slice.call(e.querySelectorAll('.a4-page-wrap'));for(var j=0;j<ws.length-1;j++){var a=ws[j].querySelector('.word-page'),b=ws[j+1].querySelector('.word-page');while(b.firstChild){var x=b.firstChild;a.appendChild(x);if(overflows(a)){b.insertBefore(x,b.firstChild);break;}}}ws=[].slice.call(e.querySelectorAll('.a4-page-wrap'));
        var currentSelection=window.getSelection();
        var activeNode=currentSelection&&currentSelection.rangeCount?currentSelection.anchorNode:null;
        for(var k=ws.length-1;k>0;k--){
            var q=ws[k].querySelector('.word-page');
            var caretInside=activeNode&&(q===activeNode||q.contains(activeNode));
            var hasLine=q.querySelector('div,p,br,li');
            if(!caretInside&&!hasLine&&!q.textContent.trim()&&!q.querySelector('img'))ws[k].remove();else break;
        }
        updatePageNumbers();
        if(savedRange){try{var restore=window.getSelection();restore.removeAllRanges();restore.addRange(savedRange);}catch(ignore){}}
        if(preserveViewport&&pageArea)pageArea.scrollTop=savedScrollTop;
        paginationBusy=false;
    }
    function runCommand(command,value){document.execCommand(command,false,value||null);getEditor().focus();markChanged();}
    function formatBlock(tag){if(!tag)return;document.execCommand('formatBlock',false,tag);getEditor().focus();markChanged();}
    function removeHighlight(){document.execCommand('hiliteColor',false,'transparent');getEditor().focus();markChanged();}
    function markChanged(){var status=document.getElementById('saveStatus');if(status)status.textContent='Unsaved changes';}
    function safeFileName(name){name=(name||'TeamBox document').replace(/[\\/:*?"<>|]+/g,'_').trim();return name||'TeamBox document';}
    function downloadWord(){var title=document.querySelector('.document-title-input').value;var html='<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'+getEditor().innerHTML+'</body></html>';var blob=new Blob(['\ufeff',html],{type:'application/msword'});var url=URL.createObjectURL(blob);var link=document.createElement('a');link.href=url;link.download=safeFileName(title)+'.doc';document.body.appendChild(link);link.click();link.remove();setTimeout(function(){URL.revokeObjectURL(url);},500);}
    function downloadPdf(){window.print();}
    var savedEditorRange=null;
    var currentHighlightColor='#fff200';
    var lastManualTextSizeAt=0;
    function saveEditorSelection(){var s=window.getSelection();if(s&&s.rangeCount&&getEditor().contains(s.anchorNode))savedEditorRange=s.getRangeAt(0).cloneRange();}
    function applyPaletteColor(command,color){if(savedEditorRange){var s=window.getSelection();s.removeAllRanges();s.addRange(savedEditorRange);}document.execCommand(command,false,color);getEditor().focus();saveEditorSelection();markChanged();}
    function restoreSavedSelection(){if(!savedEditorRange)return false;var selection=window.getSelection();selection.removeAllRanges();selection.addRange(savedEditorRange);return true;}
    function applyCustomTextSize(){
        var input=document.getElementById('customTextSize');
        var size=parseInt(input.value,10);
        if(isNaN(size))size=16;
        size=Math.max(8,Math.min(96,size));
        input.value=size;

        var editor=getEditor();
        editor.focus();
        restoreSavedSelection();

        var selection=window.getSelection();
        if(!selection || !selection.rangeCount || !editor.contains(selection.anchorNode)){
            var fallbackRange=document.createRange();
            fallbackRange.selectNodeContents(editor);
            fallbackRange.collapse(false);
            selection.removeAllRanges();
            selection.addRange(fallbackRange);
        }

        var range=selection.getRangeAt(0);
        if(range.collapsed){
// No selected text: the next text typed at the cursor uses this size.
            var typingSpan=document.createElement('span');
            typingSpan.style.fontSize=size+'px';
            typingSpan.appendChild(document.createTextNode('\u200b'));
            range.insertNode(typingSpan);

            var cursorRange=document.createRange();
            cursorRange.setStart(typingSpan.firstChild,1);
            cursorRange.collapse(true);
            selection.removeAllRanges();
            selection.addRange(cursorRange);
        }else{
// Selected text: change only the selected text.
            document.execCommand('fontSize',false,'7');
            editor.querySelectorAll('font[size="7"]').forEach(function(font){
                font.removeAttribute('size');
                font.style.fontSize=size+'px';
            });
        }

        lastManualTextSizeAt=Date.now();
        saveEditorSelection();
        markChanged();
    }
    function rgbToHex(color){
        if(!color||color==='transparent'||color==='rgba(0, 0, 0, 0)')return 'transparent';
        var values=color.match(/\d+/g);
        if(!values||values.length<3)return color;
        return '#'+values.slice(0,3).map(function(value){return parseInt(value,10).toString(16).padStart(2,'0');}).join('');
    }
    function showSelectedColors(){
        var selection=window.getSelection();
        if(!selection||!selection.rangeCount||!getEditor().contains(selection.anchorNode))return;
        var node=selection.anchorNode.nodeType===3?selection.anchorNode.parentElement:selection.anchorNode;
        if(!node)return;
        var style=window.getComputedStyle(node);
        setCurrentColorPreview('foreColor',rgbToHex(style.color));
        setCurrentColorPreview('hiliteColor',rgbToHex(style.backgroundColor));
    }
    function showSelectedTextSize(){
        if(Date.now()-lastManualTextSizeAt<700)return;
        var selection=window.getSelection();
        if(!selection||!selection.rangeCount||!getEditor().contains(selection.anchorNode))return;
        var node=selection.anchorNode.nodeType===3?selection.anchorNode.parentElement:selection.anchorNode;
        var size=parseInt(window.getComputedStyle(node).fontSize,10);
        if(size>=8&&size<=96)document.getElementById('customTextSize').value=size;
        saveEditorSelection();
    }
    function setCurrentColorPreview(command,color){
        var box=document.getElementById(command==='foreColor'?'currentTextColor':'currentHighlightColor');
        if(box)box.style.background=color;
    }
    function serialisePages(){var c=getEditor().cloneNode(true);c.querySelectorAll('.word-page-number,.photo-resize-handle,.table-resize-layer,.table-column-handle,.table-corner-handle,.table-resize-handle').forEach(function(n){n.remove();});c.querySelectorAll('.selected-photo,.table-selected').forEach(function(n){n.classList.remove('selected-photo','table-selected');});return c.innerHTML;}
    function closePalettes(){document.querySelectorAll('.palette-panel').forEach(function(p){p.classList.remove('open');});}
    (function(){
        var openButton=document.getElementById('openDocumentBtn');
        var fileInput=document.getElementById('wordFileInput');
        var openForm=document.getElementById('openDocumentForm');
        if(openButton&&fileInput&&openForm){
            openButton.addEventListener('click',function(){fileInput.value='';fileInput.click();});
            fileInput.addEventListener('change',function(){
                if(!this.files||!this.files[0])return;
                var error=teamboxUploadClientError(this.files[0],teamboxUploadRules.wordEditor);
                if(error){alert(error);this.value='';return;}
                openButton.disabled=true;
                openButton.textContent='Opening...';
                openForm.submit();
            });
        }
    })();
    (function(){var form=document.getElementById('documentForm'),editor=getEditor(),hidden=document.getElementById('documentContent');if(!form||!editor||!hidden)return;initialiseA4Pages();var addPageBtn=document.getElementById('addPageBtn');if(addPageBtn)addPageBtn.addEventListener('click',addNewBlankPage);editor.addEventListener('keydown',handleA4Enter);editor.addEventListener('keydown',handleA4Backspace);editor.addEventListener('input',function(event){markChanged();requestAnimationFrame(function(){var selection=window.getSelection();var node=selection&&selection.rangeCount?selection.anchorNode:null;var element=node&&node.nodeType===3?node.parentElement:node;var page=element&&element.closest?element.closest('.word-page'):null;if(page&&overflows(page))moveActiveLineToNextPageIfNeeded();});});document.querySelector('.document-title-input').addEventListener('input',markChanged);editor.addEventListener('mouseup',saveEditorSelection);editor.addEventListener('keyup',saveEditorSelection);var applyHighlightBtn=document.getElementById('applyHighlightBtn');applyHighlightBtn.addEventListener('mousedown',function(e){e.preventDefault();saveEditorSelection();});applyHighlightBtn.addEventListener('click',function(){if(currentHighlightColor==='transparent'){removeHighlight();}else{applyPaletteColor('hiliteColor',currentHighlightColor);}setCurrentColorPreview('hiliteColor',currentHighlightColor);});document.querySelectorAll('.palette-toggle').forEach(function(b){b.addEventListener('mousedown',function(e){e.preventDefault();saveEditorSelection();});b.addEventListener('click',function(){var panel=document.getElementById(this.dataset.target),open=!panel.classList.contains('open');closePalettes();if(open)panel.classList.add('open');});});document.querySelectorAll('.color-swatch').forEach(function(b){b.addEventListener('mousedown',function(e){e.preventDefault();});b.addEventListener('click',function(){if(this.dataset.command==='hiliteColor'){currentHighlightColor=this.dataset.color;var marker=document.querySelector('.highlight-pen-color');if(marker)marker.style.fill=this.dataset.color;}applyPaletteColor(this.dataset.command,this.dataset.color);setCurrentColorPreview(this.dataset.command,this.dataset.color);closePalettes();});});document.querySelectorAll('.other-color-btn').forEach(function(label){label.addEventListener('mousedown',function(){saveEditorSelection();});});var customTextSize=document.getElementById('customTextSize');var textSizeArrow=document.getElementById('textSizeArrow');var textSizeMenu=document.getElementById('textSizeMenu');var textSizeCombo=document.getElementById('textSizeCombo');var textSizeTimer=null;customTextSize.addEventListener('mousedown',saveEditorSelection);customTextSize.addEventListener('focus',saveEditorSelection);customTextSize.addEventListener('input',function(){clearTimeout(textSizeTimer);this.value=this.value.replace(/[^0-9]/g,'').slice(0,2);var value=parseInt(this.value,10);if(!isNaN(value)&&value>=8&&value<=96){textSizeTimer=setTimeout(applyCustomTextSize,250);}});customTextSize.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();e.stopPropagation();clearTimeout(textSizeTimer);applyCustomTextSize();}});textSizeArrow.addEventListener('mousedown',function(e){e.preventDefault();saveEditorSelection();});textSizeArrow.addEventListener('click',function(){textSizeMenu.classList.toggle('open');});textSizeMenu.querySelectorAll('button[data-size]').forEach(function(button){button.addEventListener('mousedown',function(e){e.preventDefault();});button.addEventListener('click',function(){customTextSize.value=this.dataset.size;applyCustomTextSize();textSizeMenu.classList.remove('open');});});document.addEventListener('click',function(e){if(!textSizeCombo.contains(e.target))textSizeMenu.classList.remove('open');});editor.addEventListener('mouseup',function(){showSelectedTextSize();showSelectedColors();});editor.addEventListener('keyup',function(){showSelectedTextSize();showSelectedColors();});document.querySelectorAll('.other-color-btn input[type=color]').forEach(function(input){input.addEventListener('input',function(){var preview=this.parentNode.querySelector('.other-color-preview');if(preview)preview.style.background=this.value;if(this.dataset.command==='hiliteColor'){currentHighlightColor=this.value;var marker=document.querySelector('.highlight-pen-color');if(marker)marker.style.fill=this.value;}applyPaletteColor(this.dataset.command,this.value);setCurrentColorPreview(this.dataset.command,this.value);});input.addEventListener('change',function(){closePalettes();});});document.addEventListener('click',function(e){if(!e.target.closest('.color-palette'))closePalettes();});editor.addEventListener('input',markChanged);form.addEventListener('submit',function(){
        editor.querySelectorAll('span').forEach(function(span){
            if(span.textContent==='\u200b')span.remove();
        });
        hidden.value=serialisePages();
    });var insertTableBtn=document.getElementById('insertTableBtn');
        var tableMenu=document.getElementById('tableMenu');
        var createTableBtn=document.getElementById('createTableBtn');
        var tableResizeLayer=document.getElementById('tableResizeLayer');
        var selectedTable=null;
        var tableResizeState=null;

        function updateTableResizeLayer(){
            if(!selectedTable)return;
            var rect=selectedTable.getBoundingClientRect();
            tableResizeLayer.style.left=rect.left+'px';
            tableResizeLayer.style.top=rect.top+'px';
            tableResizeLayer.style.width=rect.width+'px';
            tableResizeLayer.style.height=rect.height+'px';
            tableResizeLayer.innerHTML='';
            var row=selectedTable.rows[0];
            if(row){
                for(var i=0;i<row.cells.length-1;i++){
                    var cellRect=row.cells[i].getBoundingClientRect();
                    var handle=document.createElement('span');
                    handle.className='table-column-handle';
                    handle.style.left=(cellRect.right-rect.left)+'px';
                    handle.dataset.column=i;
                    handle.addEventListener('mousedown',beginColumnResize);
                    tableResizeLayer.appendChild(handle);
                }
            }
            ['nw','n','ne','e','se','s','sw','w'].forEach(function(direction){
                var handle=document.createElement('span');
                handle.className='table-resize-handle '+direction;
                handle.dataset.direction=direction;
                handle.setAttribute('contenteditable','false');
                handle.title='Resize table '+direction;
                handle.addEventListener('mousedown',beginWholeTableResize);
                tableResizeLayer.appendChild(handle);
            });
        }
        function selectTable(table){
            if(selectedTable)selectedTable.classList.remove('table-selected');
            selectedTable=table;
            if(!table){tableResizeLayer.classList.remove('active');return;}
            table.classList.add('editor-table','table-selected');
            tableResizeLayer.classList.add('active');
            requestAnimationFrame(updateTableResizeLayer);
        }
        function ensureColumnWidths(table){
            var row=table.rows[0];
            var width=table.getBoundingClientRect().width;
            if(!row)return;
            Array.from(row.cells).forEach(function(cell){
                if(!cell.style.width)cell.style.width=(cell.getBoundingClientRect().width/width*100)+'%';
            });
        }
        function beginColumnResize(event){
            event.preventDefault();event.stopPropagation();
            ensureColumnWidths(selectedTable);
            var index=parseInt(event.currentTarget.dataset.column,10);
            var row=selectedTable.rows[0];
            var left=row.cells[index],right=row.cells[index+1];
            tableResizeState={type:'column',startX:event.clientX,left:left,right:right,leftWidth:left.getBoundingClientRect().width,rightWidth:right.getBoundingClientRect().width,tableWidth:selectedTable.getBoundingClientRect().width};
            document.addEventListener('mousemove',resizeTable);
            document.addEventListener('mouseup',endTableResize);
        }
        function beginWholeTableResize(event){
            if(!selectedTable)return;
            event.preventDefault();event.stopPropagation();
            var page=selectedTable.closest('.word-page');
            if(!page)return;
            var pageStyle=window.getComputedStyle(page);
            var tableStyle=window.getComputedStyle(selectedTable);
            var contentWidth=page.clientWidth-(parseFloat(pageStyle.paddingLeft)||0)-(parseFloat(pageStyle.paddingRight)||0);
            var contentHeight=page.clientHeight-(parseFloat(pageStyle.paddingTop)||0)-(parseFloat(pageStyle.paddingBottom)||0);
            var rect=selectedTable.getBoundingClientRect();
            tableResizeState={
                type:'table',direction:event.currentTarget.dataset.direction||'se',
                startX:event.clientX,startY:event.clientY,startWidth:rect.width,startHeight:rect.height,
                startMarginLeft:parseFloat(tableStyle.marginLeft)||0,startMarginTop:parseFloat(tableStyle.marginTop)||0,
                pageWidth:Math.max(1,contentWidth),pageHeight:Math.max(1,contentHeight)
            };
            document.body.classList.add('table-resizing');
            document.addEventListener('mousemove',resizeTable);
            document.addEventListener('mouseup',endTableResize);
        }
        function resizeTable(event){
            if(!tableResizeState||!selectedTable)return;
            var dx=event.clientX-tableResizeState.startX;
            if(tableResizeState.type==='column'){
                var min=45,total=tableResizeState.leftWidth+tableResizeState.rightWidth;
                var newLeft=Math.max(min,Math.min(total-min,tableResizeState.leftWidth+dx));
                tableResizeState.left.style.width=(newLeft/tableResizeState.tableWidth*100)+'%';
                tableResizeState.right.style.width=((total-newLeft)/tableResizeState.tableWidth*100)+'%';
            }else{
                var dy=event.clientY-tableResizeState.startY;
                var direction=tableResizeState.direction;
                var minWidth=120,minHeight=50;
                var newWidth=tableResizeState.startWidth;
                var newHeight=tableResizeState.startHeight;
                var newMarginLeft=tableResizeState.startMarginLeft;
                var newMarginTop=tableResizeState.startMarginTop;
                if(direction.indexOf('e')!==-1)newWidth=tableResizeState.startWidth+dx;
                if(direction.indexOf('w')!==-1){newWidth=tableResizeState.startWidth-dx;newMarginLeft=tableResizeState.startMarginLeft+dx;}
                if(direction.indexOf('s')!==-1)newHeight=tableResizeState.startHeight+dy;
                if(direction.indexOf('n')!==-1){newHeight=tableResizeState.startHeight-dy;newMarginTop=tableResizeState.startMarginTop+dy;}
                newWidth=Math.max(minWidth,Math.min(tableResizeState.pageWidth,newWidth));
                newHeight=Math.max(minHeight,Math.min(tableResizeState.pageHeight,newHeight));
                newMarginLeft=Math.max(0,Math.min(tableResizeState.pageWidth-newWidth,newMarginLeft));
                newMarginTop=Math.max(0,newMarginTop);
                selectedTable.style.width=(newWidth/tableResizeState.pageWidth*100).toFixed(2)+'%';
                selectedTable.style.height=newHeight.toFixed(0)+'px';
                selectedTable.style.marginLeft=newMarginLeft.toFixed(0)+'px';
                selectedTable.style.marginTop=newMarginTop.toFixed(0)+'px';
                selectedTable.style.marginRight='auto';
            }
            updateTableResizeLayer();
            markChanged();
        }
        function endTableResize(){
            tableResizeState=null;
            document.body.classList.remove('table-resizing');
            document.removeEventListener('mousemove',resizeTable);
            document.removeEventListener('mouseup',endTableResize);
            requestAnimationFrame(function(){paginateA4Pages(false);updateTableResizeLayer();});
        }
        getEditor().addEventListener('click',function(event){
            var table=event.target.closest('table.editor-table,table.imported-table');
            if(table)selectTable(table);
            else if(!tableResizeLayer.contains(event.target))selectTable(null);
        });
        window.addEventListener('resize',updateTableResizeLayer);
        document.querySelector('.page-area').addEventListener('scroll',updateTableResizeLayer);
        insertTableBtn.addEventListener('mousedown',function(event){event.preventDefault();saveEditorSelection();});
        insertTableBtn.addEventListener('click',function(event){
            event.stopPropagation();
            tableMenu.classList.toggle('open');
            tableMenu.setAttribute('aria-hidden',tableMenu.classList.contains('open')?'false':'true');
        });
        tableMenu.addEventListener('click',function(event){event.stopPropagation();});
        document.addEventListener('click',function(){tableMenu.classList.remove('open');tableMenu.setAttribute('aria-hidden','true');});
        createTableBtn.addEventListener('click',function(){
            var rows=Math.max(1,Math.min(20,parseInt(document.getElementById('tableRows').value,10)||1));
            var columns=Math.max(1,Math.min(10,parseInt(document.getElementById('tableColumns').value,10)||1));
            var table=document.createElement('table');
            table.className='editor-table';
            var tbody=document.createElement('tbody');
            for(var row=0;row<rows;row++){
                var tr=document.createElement('tr');
                for(var column=0;column<columns;column++){
                    var td=document.createElement('td');
                    td.appendChild(document.createElement('br'));
                    tr.appendChild(td);
                }
                tbody.appendChild(tr);
            }
            table.appendChild(tbody);
            restoreSavedSelection();
            var selection=window.getSelection();
            if(!selection||!selection.rangeCount||!getEditor().contains(selection.anchorNode)){
                var pages=getEditor().querySelectorAll('.word-page');
                var page=pages[pages.length-1];
                page.appendChild(table);
            }else{
                var range=selection.getRangeAt(0);
                range.deleteContents();
                range.insertNode(table);
            }
            var spacer=document.createElement('div');
            spacer.appendChild(document.createElement('br'));
            table.parentNode.insertBefore(spacer,table.nextSibling);
            var firstCell=table.querySelector('td');
            var caret=document.createRange();
            caret.selectNodeContents(firstCell);
            caret.collapse(true);
            selection.removeAllRanges();selection.addRange(caret);
            firstCell.focus();
            savedEditorRange=caret.cloneRange();
            selectTable(table);
            tableMenu.classList.remove('open');
            markChanged();
            requestAnimationFrame(function(){paginateA4Pages(false);});
        });
        var insertPhotoBtn=document.getElementById('insertPhotoBtn');
        var photoInput=document.getElementById('photoInput');
        var selectedPhotoWrapper=null;
        var resizeState=null;

        function addPhotoHandles(wrapper){
            if(wrapper.querySelector('.photo-resize-handle'))return;
            ['nw','ne','sw','se'].forEach(function(corner){
                var handle=document.createElement('span');
                handle.className='photo-resize-handle '+corner;
                handle.dataset.corner=corner;
                handle.setAttribute('contenteditable','false');
                handle.addEventListener('mousedown',beginPhotoResize);
                wrapper.appendChild(handle);
            });
        }
        function ensurePhotoWrapper(photo){
            var wrapper=photo.closest('.photo-wrapper');
            if(!wrapper){
                wrapper=document.createElement('span');
                wrapper.className='photo-wrapper';
                wrapper.setAttribute('contenteditable','false');
                var currentWidth=photo.getBoundingClientRect().width;
                var editorWidth=getEditor().clientWidth;
                wrapper.style.width=Math.max(10,Math.min(100,currentWidth/editorWidth*100))+'%';
                photo.parentNode.insertBefore(wrapper,photo);
                wrapper.appendChild(photo);
                photo.style.width='100%';
                photo.style.height='auto';
            }
            addPhotoHandles(wrapper);
            return wrapper;
        }
        function selectPhoto(photo){
            if(selectedPhotoWrapper)selectedPhotoWrapper.classList.remove('selected-photo');
            selectedPhotoWrapper=null;
            if(!photo)return;
            selectedPhotoWrapper=ensurePhotoWrapper(photo);
            selectedPhotoWrapper.classList.add('selected-photo');
        }
        function beginPhotoResize(event){
            if(!selectedPhotoWrapper)return;
            event.preventDefault();
            event.stopPropagation();
            var rect=selectedPhotoWrapper.getBoundingClientRect();
            resizeState={corner:event.currentTarget.dataset.corner,startX:event.clientX,startY:event.clientY,startWidth:rect.width};
            document.addEventListener('mousemove',resizePhoto);
            document.addEventListener('mouseup',endPhotoResize);
        }
        function resizePhoto(event){
            if(!resizeState||!selectedPhotoWrapper)return;
            var dx=event.clientX-resizeState.startX;
            var direction=resizeState.corner.indexOf('e')!==-1?1:-1;
            var newWidth=resizeState.startWidth+(dx*direction);
            var editorWidth=getEditor().clientWidth;
            var percent=Math.max(10,Math.min(100,newWidth/editorWidth*100));
            selectedPhotoWrapper.style.width=percent+'%';
            markChanged();requestAnimationFrame(function(){paginateA4Pages(true);});
        }
        function endPhotoResize(){
            resizeState=null;
            document.removeEventListener('mousemove',resizePhoto);
            document.removeEventListener('mouseup',endPhotoResize);
            saveEditorSelection();
        }

// Upgrade photos already stored in older documents.
        getEditor().querySelectorAll('img').forEach(function(photo){
            photo.setAttribute('draggable','false');
            ensurePhotoWrapper(photo);
        });

        insertPhotoBtn.addEventListener('mousedown',function(e){e.preventDefault();saveEditorSelection();});
        insertPhotoBtn.addEventListener('click',function(){photoInput.value='';photoInput.click();});
        photoInput.addEventListener('change',function(){
            var file=this.files&&this.files[0];
            if(!file)return;
            var error=teamboxUploadClientError(file,teamboxUploadRules.editorImage);
            if(error){alert(error);this.value='';return;}
            var reader=new FileReader();
            reader.onload=function(){
                restoreSavedSelection();
                getEditor().focus();
                document.execCommand('insertImage',false,reader.result);
                var images=getEditor().querySelectorAll('img');
                var photo=images[images.length-1];
                if(photo){
                    photo.setAttribute('alt',file.name);
                    photo.setAttribute('draggable','false');
                    var wrapper=ensurePhotoWrapper(photo);
                    wrapper.style.width='60%';
                    selectPhoto(photo);
                }
                markChanged();requestAnimationFrame(function(){paginateA4Pages(true);});
                saveEditorSelection();
            };
            reader.readAsDataURL(file);
        });
        getEditor().addEventListener('click',function(event){
            if(event.target.tagName==='IMG'){
                event.preventDefault();
                selectPhoto(event.target);
            }else if(!event.target.closest('.photo-wrapper')){
                selectPhoto(null);
            }
        });
        var isDirty=false;
        var allowUnload=false;
        function setDocumentDirty(){
            isDirty=true;
            var status=document.getElementById('saveStatus');
            if(status)status.textContent='Unsaved changes';
        }
        editor.addEventListener('input',setDocumentDirty);
        document.querySelector('.document-title-input').addEventListener('input',setDocumentDirty);
        var baseMarkChanged=markChanged;
        markChanged=function(){setDocumentDirty();baseMarkChanged();};
        function cleanEditorForSave(){
            editor.querySelectorAll('span').forEach(function(span){if(span.textContent==='\u200b')span.remove();});
            hidden.value=serialisePages();
        }
        form.addEventListener('submit',function(){cleanEditorForSave();allowUnload=true;isDirty=false;});
        window.addEventListener('beforeunload',function(event){
            if(!isDirty||allowUnload)return;
            event.preventDefault();
            event.returnValue='';
        });

        document.getElementById('downloadWordBtn').addEventListener('click',downloadWord);document.getElementById('downloadPdfBtn').addEventListener('click',downloadPdf);document.addEventListener('keydown',function(e){if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='s'){e.preventDefault();hidden.value=serialisePages();var save=form.querySelector('[name="saveDocument"]');if(save)save.click();}});})();
