// Extracted from original inline script 1
            function switchGroup(groupId) {
                window.location.href = 'student_task.php?group_id=' + groupId;
            }

// Extracted from original inline script 2
    function updateAssignmentMode() {
        var mode = document.getElementById('assignmentMode');
        var row = document.getElementById('assignedMemberRow');
        var member = document.getElementById('assignedTo');
        if (!mode || !row || !member) return;
        var isFree = mode.value === 'free';
        row.style.display = isFree ? 'none' : 'block';
        member.required = !isFree;
        if (isFree) member.value = '';
    }
    document.addEventListener('DOMContentLoaded', function () {
        var mode = document.getElementById('assignmentMode');
        if (mode) {
            mode.addEventListener('change', updateAssignmentMode);
            updateAssignmentMode();
        }
    });

    function openCreateTaskModal() {
        const modal = document.getElementById('createTaskModal');
        if (modal) {
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
        }
    }

    function closeCreateTaskModal() {
        const modal = document.getElementById('createTaskModal');
        if (modal) {
            modal.classList.remove('active');
            document.body.style.overflow = '';
        }
    }

    document.addEventListener('click', function (e) {
        const createModal = document.getElementById('createTaskModal');
        if (createModal && e.target === createModal) closeCreateTaskModal();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeCreateTaskModal();
        }
    });

// Extracted from original inline script 3
    const contributionFile = document.getElementById('contributionFile');
    const contributionFileName = document.getElementById('contributionFileName');
    if (contributionFile && contributionFileName) {
        contributionFile.addEventListener('change', function () {
            contributionFileName.textContent = this.files.length
                ? this.files[0].name
                : 'No file selected.';
        });
    }

// Extracted from original inline script 4
    (function(){var b=document.getElementById('teacherSubmissionToggle'),p=document.getElementById('teacherSubmissionBody');if(!b||!p)return;b.addEventListener('click',function(){var open=b.getAttribute('aria-expanded')==='true';b.setAttribute('aria-expanded',open?'false':'true');p.classList.toggle('open',!open);});})();

// Extracted from original inline script 5
    (function(){
        var modal=document.getElementById('milestoneTaskModal'),idInput=document.getElementById('milestoneTaskID'),nameText=document.getElementById('milestoneTaskName'),form=document.getElementById('milestoneTaskForm');
        if(!modal||!idInput||!form)return;
        function closeModal(){modal.classList.remove('open');form.querySelectorAll('input[type=checkbox]').forEach(function(c){c.checked=false;});}
        document.querySelectorAll('.milestone-task-btn').forEach(function(button){button.addEventListener('click',function(){idInput.value=this.dataset.milestoneId;nameText.textContent='Add files to: '+this.dataset.milestoneName;modal.classList.add('open');});});
        document.getElementById('milestoneTaskClose').addEventListener('click',closeModal);
        document.getElementById('milestoneTaskCancel').addEventListener('click',closeModal);
        modal.addEventListener('click',function(e){if(e.target===modal)closeModal();});
        form.addEventListener('submit',function(e){var checked=form.querySelectorAll('input[name="completedTaskIDs[]"]:checked');if(!checked.length){e.preventDefault();alert('Please tick at least one completed task that has files.');}});
        document.addEventListener('keydown',function(e){if(e.key==='Escape'&&modal.classList.contains('open'))closeModal();});
    })();
