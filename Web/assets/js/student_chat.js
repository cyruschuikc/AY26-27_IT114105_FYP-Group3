    function openDMChat(memberStudentID) {
        var groupId = studentChatConfig.groupId;
        window.location.href = 'student_chat.php?group_id=' + groupId + '&dm=' + memberStudentID;
    }

    (function () {
        var area = document.getElementById('messageArea');
        if (area) {
            area.scrollTop = area.scrollHeight;
        }
    })();

    (function () {
        var input        = document.getElementById('messageInput');
        var sendBtn      = document.getElementById('sendButton');
        var form         = document.getElementById('chatForm');
        var charCount    = document.getElementById('charCount');
        var fileInput    = document.getElementById('chatFile');
        var attachBtn    = document.getElementById('attachBtn');
        var selectedFiles = document.getElementById('selectedFiles');

        if (!input || !sendBtn || !form) return;

        var MAX_LEN = 1000;
        var selectedFilesStore = [];

        function autoResize() {
            input.style.height = '46px';
            var newHeight = Math.min(input.scrollHeight, 110);
            input.style.height = newHeight + 'px';
        }

        function updateState() {
            var len = input.value.length;
            var hasText = (input.value.trim() !== '');
            var hasFile = selectedFilesStore.length > 0;

            sendBtn.disabled = !(hasText || hasFile);

            if (charCount) {
                charCount.textContent = len + ' / ' + MAX_LEN;
                charCount.style.color = (len > MAX_LEN) ? '#d32f2f' : '';
            }

            autoResize();
        }

        input.focus();
        input.addEventListener('input', updateState);

        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();

                var hasText = (input.value.trim() !== '');
                var hasFile = selectedFilesStore.length > 0;

                if (hasText || hasFile) {
                    form.submit();
                }
            }
        });

        window.onFileSelected = function () {
            if (!fileInput || !fileInput.files) return;

            var newlySelected = Array.prototype.slice.call(fileInput.files);

            newlySelected.forEach(function (file) {
                var duplicate = selectedFilesStore.some(function (existingFile) {
                    return existingFile.name === file.name
                        && existingFile.size === file.size
                        && existingFile.lastModified === file.lastModified;
                });

                if (!duplicate && selectedFilesStore.length < 10) {
                    selectedFilesStore.push(file);
                }
            });

            if (selectedFilesStore.length >= 10 && newlySelected.length > 0) {
                selectedFilesStore = selectedFilesStore.slice(0, 10);
            }

            syncFileInput();
            renderSelectedFiles();
            updateState();
            input.focus();
        };

        function syncFileInput() {
            if (!fileInput) return;

            var transfer = new DataTransfer();
            selectedFilesStore.forEach(function (file) {
                transfer.items.add(file);
            });
            fileInput.files = transfer.files;
        }

        function renderSelectedFiles() {
            if (!selectedFiles) return;

            selectedFiles.innerHTML = '';

            selectedFilesStore.forEach(function (file, index) {
                var item = document.createElement('div');
                item.className = 'selected-file-item';

                var name = document.createElement('span');
                name.textContent = file.name;
                item.appendChild(name);

                var removeButton = document.createElement('button');
                removeButton.type = 'button';
                removeButton.textContent = '×';
                removeButton.title = 'Remove this file';
                removeButton.setAttribute('aria-label', 'Remove ' + file.name);
                removeButton.addEventListener('click', function () {
                    selectedFilesStore.splice(index, 1);
                    syncFileInput();
                    renderSelectedFiles();
                    updateState();
                });
                item.appendChild(removeButton);
                selectedFiles.appendChild(item);
            });

            selectedFiles.classList.toggle('visible', selectedFilesStore.length > 0);
            if (attachBtn) {
                attachBtn.classList.toggle('has-file', selectedFilesStore.length > 0);
            }
        }

        window.clearSelectedFile = function () {
            selectedFilesStore = [];
            syncFileInput();
            renderSelectedFiles();
            updateState();
            input.focus();
        };

        updateState();
        autoResize();
    })();

    (function () {
        var emojiBtn    = document.getElementById('emojiButton');
        var picker      = document.getElementById('emojiPicker');
        var closeBtn    = document.getElementById('emojiClose');
        var grid        = document.getElementById('emojiGrid');
        var scrollArea  = document.getElementById('emojiScroll');
        var catBtns     = document.querySelectorAll('.emoji-cat-btn');
        var input       = document.getElementById('messageInput');

        if (!emojiBtn || !picker || !grid) return;

        var EMOJIS = {
            smileys: [
                '😀','😃','😄','😁','😆','😅','😂','🤣','😊','😇',
                '🙂','🙃','😉','😌','😍','🥰','😘','😗','😙','😚',
                '😋','😛','😝','😜','🤪','🤨','🧐','🤓','😎','🥳',
                '😏','😒','😞','😔','😟','😕','🙁','😣','😖','😫',
                '😩','🥺','😢','😭','😤','😠','😡','🤬','🤯','😳',
                '🥵','🥶','😱','😨','😰','😥','😓','🤗','🤔','🤭',
                '🤫','🤥','😶','😐','😑','😬','🙄','😯','😦','😧',
                '😮','😲','🥱','😴','🤤','😪','😵','🤐','🥴','🤢',
                '🤮','🤧','😷','🤒','🤕','🤑','🤠','😈','👿','👹',
                '👺','🤡','💩','👻','💀','👽','🤖','😺','😸','😹'
            ],
            gestures: [
                '👍','👎','👌','✌️','🤞','🤟','🤘','🤙','👈','👉',
                '👆','👇','☝️','✋','🤚','🖐️','🖖','👋','🤝','🙏',
                '✍️','💅','🤳','💪','🦾','🦵','🦶','👂','🦻','👃',
                '👀','👁️','👅','👄','💋','🫶','🫰','🫱','🫲','🫳',
                '🤌','🤏','🫴','🫵','👏','🙌','👐','🤲','🤜','🤛',
                '✊','👊','🖕','🖐️','💪','🦿','🦴','👣','🧠','🫀'
            ],
            hearts: [
                '❤️','🧡','💛','💚','💙','💜','🖤','🤍','🤎','💔',
                '❣️','💕','💞','💓','💗','💖','💘','💝','💟','♥️',
                '💌','💋','👩‍❤️‍👨','👨‍❤️‍👨','👩‍❤️‍👩','💑','💏','👪','👨‍👩‍👧','👨‍👩‍👦'
            ],
            animals: [
                '🐶','🐱','🐭','🐹','🐰','🦊','🐻','🐼','🐨','🐯',
                '🦁','🐮','🐷','🐸','🐵','🙈','🙉','🙊','🐒','🐔',
                '🐧','🐦','🐤','🐣','🐥','🦆','🦅','🦉','🦇','🐺',
                '🐗','🐴','🦄','🐝','🐛','🦋','🐌','🐞','🐜','🦟',
                '🦗','🕷️','🕸️','🦂','🐢','🐍','🦎','🦖','🦕','🐙',
                '🦑','🦐','🦞','🦀','🐡','🐠','🐟','🐬','🐳','🐋'
            ],
            food: [
                '🍏','🍎','🍐','🍊','🍋','🍌','🍉','🍇','🍓','🫐',
                '🍈','🍒','🍑','🥭','🍍','🥥','🥝','🍅','🍆','🥑',
                '🥦','🥬','🥒','🌶️','🫑','🌽','🥕','🫒','🧄','🧅',
                '🥔','🍠','🥐','🥯','🍞','🥖','🥨','🧀','🥚','🍳',
                '🧈','🥞','🧇','🥓','🥩','🍗','🍖','🦴','🌭','🍔',
                '🍟','🍕','🫓','🥪','🥙','🧆','🌮','🌯','🫔','🥗'
            ],
            objects: [
                '💡','🔦','🕯️','🪔','🧯','🛢️','💸','💵','💴','💶',
                '💷','🪙','💰','💳','💎','⚖️','🪜','🧰','🪛','🔧',
                '🔨','⚒️','🛠️','⛏️','🪚','🔩','⚙️','🪤','🧱','⛓️',
                '🧲','🔫','💣','🧨','🪓','🔪','🗡️','⚔️','🛡️','🚬',
                '⚰️','🪦','⚱️','🏺','🔮','📿','🧿','💈','⚗️','🔭'
            ],
            symbols: [
                '✅','❌','⭕','🚫','💯','🔴','🟠','🟡','🟢','🔵',
                '🟣','⚫','⚪','🟤','🔶','🔷','🔸','🔹','🔺','🔻',
                '💠','🔘','🔳','🔲','▪️','▫️','◾','◽','◼️','◻️',
                '🟥','🟧','🟨','🟩','🟦','🟪','⬛','⬜','🟫','🔈',
                '🔇','🔉','🔊','🔔','🔕','📣','📢','💬','💭','🗯️'
            ]
        };

        var currentCat = 'smileys';

        function renderEmojis(cat) {
            grid.innerHTML = '';
            var list = EMOJIS[cat] || [];

            list.forEach(function (emoji) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'emoji-item';
                btn.textContent = emoji;
                btn.title = emoji;

                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    insertEmoji(emoji);
                });

                grid.appendChild(btn);
            });

            if (scrollArea) scrollArea.scrollTop = 0;
        }

        function insertEmoji(emoji) {
            if (!input) return;

            var start = input.selectionStart || 0;
            var end   = input.selectionEnd || 0;
            var value = input.value;

            input.value = value.slice(0, start) + emoji + value.slice(end);

            var newPos = start + emoji.length;
            input.setSelectionRange(newPos, newPos);
            input.focus();

            input.dispatchEvent(new Event('input'));
        }

        function openPicker() {
            picker.classList.add('open');
            emojiBtn.classList.add('active');
            renderEmojis(currentCat);
        }

        function closePicker() {
            picker.classList.remove('open');
            emojiBtn.classList.remove('active');
        }

        function togglePicker() {
            if (picker.classList.contains('open')) {
                closePicker();
            } else {
                openPicker();
            }
        }

        emojiBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            togglePicker();
        });

        if (closeBtn) {
            closeBtn.addEventListener('click', function (e) {
                e.preventDefault();
                closePicker();
            });
        }

        catBtns.forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();

                catBtns.forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');

                currentCat = btn.getAttribute('data-cat');
                renderEmojis(currentCat);
            });
        });

        document.addEventListener('click', function (e) {
            if (!picker.contains(e.target) && e.target !== emojiBtn) {
                closePicker();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closePicker();
            }
        });

        closePicker();
    })();

    (function () {
        var attachBtn  = document.getElementById('attachBtn');
        var attachMenu = document.getElementById('attachMenu');
        if (!attachBtn || !attachMenu) return;

        attachBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            attachMenu.classList.toggle('open');
        });

        document.addEventListener('click', function (e) {
            if (!attachMenu.contains(e.target) && e.target !== attachBtn) {
                attachMenu.classList.remove('open');
            }
        });

        window.chooseUploadFile = function () {
            attachMenu.classList.remove('open');
            var fileInput = document.getElementById('chatFile');
            if (fileInput) {
                fileInput.value = '';
                fileInput.click();
            }
        };

        window.openVoteModal = function () {
            attachMenu.classList.remove('open');
            var modal = document.getElementById('voteModal');
            if (modal) {
                modal.classList.add('active');
                setTimeout(function () {
                    var t = document.getElementById('pollTitle');
                    if (t) t.focus();
                }, 100);
            }
        };
    })();

    (function () {
        var modal    = document.getElementById('voteModal');
        var closeBtn = document.getElementById('voteModalClose');
        var addOptBtn= document.getElementById('voteAddOption');
        var options  = document.getElementById('voteOptions');
        if (!modal) return;

        function updateRemoveVisibility() {
            if (!options) return;
            var rows = options.querySelectorAll('.vote-option-row');
            var deletable = rows.length > 2;
            rows.forEach(function (row) {
                row.classList.toggle('deletable', deletable);
            });
        }

        window.removeVoteOption = function (btn) {
            if (!options) return;
            var rows = options.querySelectorAll('.vote-option-row');
            if (rows.length <= 2) return;

            var row = btn.parentNode;
            if (row && row.parentNode === options) {
                options.removeChild(row);
            }
            updateRemoveVisibility();
        };

        function closeModal() {
            modal.classList.remove('active');
        }

        if (closeBtn) {
            closeBtn.addEventListener('click', closeModal);
        }

        modal.addEventListener('click', function (e) {
            if (e.target === modal) closeModal();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal.classList.contains('active')) {
                closeModal();
            }
        });

        if (addOptBtn && options) {
            addOptBtn.addEventListener('click', function () {
                var count = options.querySelectorAll('.vote-option-row').length;
                if (count >= 10) return;

                var row = document.createElement('div');
                row.className = 'vote-option-row';

                var inp = document.createElement('input');
                inp.type = 'text';
                inp.name = 'pollOption[]';
                inp.className = 'vote-input vote-option-input';
                inp.placeholder = 'Option ' + (count + 1);

                var rm = document.createElement('button');
                rm.type = 'button';
                rm.className = 'vote-remove-option';
                rm.title = 'Remove option';
                rm.textContent = '−';
                rm.onclick = function () { window.removeVoteOption(rm); };

                row.appendChild(inp);
                row.appendChild(rm);
                options.appendChild(row);

                inp.focus();
                updateRemoveVisibility();
            });

            updateRemoveVisibility();
        }
    })();

    function votePoll(pollId, optionId) {
        var formData = new FormData();
        formData.append('votePoll', '1');
        formData.append('poll_id', pollId);
        formData.append('option_id', optionId);

        fetch(studentChatConfig.chatUrl, {
            method: 'POST',
            body: formData
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.ok) return;

                var card = document.querySelector('.poll-card[data-poll-id="' + pollId + '"]');
                if (!card) return;

                var optionBtns = card.querySelectorAll('.poll-option');
                optionBtns.forEach(function (btn) {
                    var oid = parseInt(btn.getAttribute('data-option-id'), 10);
                    var count = data.counts[oid] || 0;
                    var pct = data.total > 0 ? Math.round(count / data.total * 100) : 0;

                    var bar   = btn.querySelector('.poll-option-bar');
                    var label = btn.querySelector('.poll-option-label');
                    var cnt   = btn.querySelector('.poll-option-count');

                    if (bar) bar.style.width = pct + '%';
                    if (cnt) cnt.textContent = count + ' (' + pct + '%)';

                    if (label) {
                        var raw = label.textContent.replace(/^✓\s*/, '').trim();
                        if (oid === data.voted) {
                            label.textContent = '✓ ' + raw;
                        } else {
                            label.textContent = raw;
                        }
                    }

                    btn.classList.toggle('voted', oid === data.voted);
                });

                var totalEl = card.querySelector('.poll-total');
                if (totalEl) {
                    totalEl.textContent = data.total + ' vote' + (data.total !== 1 ? 's' : '');
                }
            })
            .catch(function () { /* ignore */ });
    }

    function toggleMsgMenu(e, msgId) {
        if (e) e.stopPropagation();
        var menu = document.getElementById('msgMenu-' + msgId);
        if (!menu) return;

        var allOpen = document.querySelectorAll('.msg-menu.open');
        for (var i = 0; i < allOpen.length; i++) {
            if (allOpen[i] !== menu) allOpen[i].classList.remove('open');
        }
        menu.classList.toggle('open');
    }

    document.addEventListener('click', function (e) {
        var t = e.target;
        var insideMenu = false;
        var node = t;
        while (node) {
            if (node.classList && (node.classList.contains('msg-menu') || node.classList.contains('msg-menu-btn'))) {
                insideMenu = true;
                break;
            }
            node = node.parentNode;
        }
        if (!insideMenu) {
            var allOpen = document.querySelectorAll('.msg-menu.open');
            for (var i = 0; i < allOpen.length; i++) {
                allOpen[i].classList.remove('open');
            }
        }
    });

    function pinMessage(msgId) {
        var url = studentChatConfig.messageUrl;

        var formData = new FormData();
        formData.append('pinMessage', '1');
        formData.append('message_id', msgId);

        fetch(url, { method: 'POST', body: formData })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.ok) {
                    window.location.reload();
                } else {
                    alert('Could not update the pin status.');
                }
            })
            .catch(function () { alert('Request failed.'); });
    }

    function unpinMessage(msgId) {
        var url = studentChatConfig.messageUrl;

        var formData = new FormData();
        formData.append('pinMessage', '1');
        formData.append('message_id', msgId);

        fetch(url, { method: 'POST', body: formData })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.ok) {
                    window.location.reload();
                } else {
                    alert('Could not unpin this message.');
                }
            })
            .catch(function () { alert('Request failed.'); });
    }

    function deleteMessage(msgId) {
        if (!confirm('Delete this message?')) return;

        var url = studentChatConfig.messageUrl;

        var formData = new FormData();
        formData.append('deleteMessage', '1');
        formData.append('message_id', msgId);

        fetch(url, { method: 'POST', body: formData })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.ok) {
                    window.location.reload();
                } else {
                    alert('Could not delete this message.');
                }
            })
            .catch(function () { alert('Request failed.'); });
    }

    function togglePinnedBar() {
        var bar = document.getElementById('pinnedBar');
        var btn = document.getElementById('pinnedToggleBtn');
        if (!bar) return;
        bar.classList.toggle('collapsed');
        if (btn) btn.textContent = bar.classList.contains('collapsed') ? 'Show' : 'Hide';
    }

    function scrollToMessage(msgId) {
        var row = document.querySelector('.message-row[data-msg-id="' + msgId + '"]');
        if (!row) return;

        row.scrollIntoView({ behavior: 'smooth', block: 'center' });

        row.classList.remove('highlight-flash');
        void row.offsetWidth;
        row.classList.add('highlight-flash');

        setTimeout(function () {
            row.classList.remove('highlight-flash');
        }, 1700);
    }
