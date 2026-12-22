// Extracted from original inline script 1
            function switchGroup(groupId) {
                window.location.href = 'student_create_group.php?group_id=' + groupId;
            }

// Extracted from original inline script 2
    (function () {
        var projectSelect = document.getElementById('projectID');
        var readout = document.getElementById('teamSizeReadout');
        if (!projectSelect || !readout) return;

        function syncTeamRule() {
            var option = projectSelect.options[projectSelect.selectedIndex];
            var maxMembers = option ? parseInt(option.getAttribute('data-max-members'), 10) : 0;
            var topicMode = option ? option.getAttribute('data-topic-mode') : '';
            if (!projectSelect.value || !maxMembers) {
                readout.textContent = 'Select a project to see the team size set by your teacher.';
                return;
            }

            var topicLabels = {
                Fixed: 'Fixed topic',
                Multi: 'Multi-select topics',
                Self: 'Self-selected topic'
            };
            readout.innerHTML = '<strong>' + maxMembers + ' members per team</strong>'
                + '<br>Set by your teacher · ' + (topicLabels[topicMode] || 'Topic allocation');
        }

        projectSelect.addEventListener('change', syncTeamRule);
        syncTeamRule();
    })();

    // Auto-fill Student Name
    (function () {
        var inputId   = document.getElementById('inviteStudentNo');
        var inputName = document.getElementById('inviteStudentName');
        var timer     = null;

        if (!inputId || !inputName) return;

        inputId.addEventListener('input', function () {
            var no = inputId.value.trim();

            inputName.value = '';
            inputName.style.background = '';
            inputName.style.color = '';

            if (no === '') return;

            clearTimeout(timer);
            timer = setTimeout(function () {

                fetch('get_student_name.php?student_no=' + encodeURIComponent(no))
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        if (data && data.name) {
                            inputName.value = data.name;
                            inputName.style.background = '#eaf7ee';
                            inputName.style.color = '#176b2c';
                        } else {
                            inputName.value = 'Not found';
                            inputName.style.background = '#fdeeee';
                            inputName.style.color = '#a21b1b';
                        }
                    })
                    .catch(function () {
                        inputName.value = '';
                    });

            }, 300);
        });
    })();

    // Leave Group（單次確認）
    function confirmLeaveGroup(groupID) {
        if (!confirm('Leave this group?\n\nAre you sure?')) {
            return;
        }
        document.getElementById('leaveGroupID').value = groupID;
        document.getElementById('leaveGroupForm').submit();
    }
