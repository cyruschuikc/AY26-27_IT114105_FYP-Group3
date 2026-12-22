    (function () {
        var modal = document.getElementById('eventModal');
        var openBtn = document.getElementById('openEventModal');
        var closeBtn = document.getElementById('closeEventModal');
        var cancelBtn = document.getElementById('cancelEventModal');
        var eventType = document.getElementById('eventType');
        var groupField = document.getElementById('eventGroupField');
        var groupSelect = document.getElementById('eventGroupSelect');
        var eventDate = document.getElementById('eventDate');
        var startTime = document.getElementById('eventStartTime');
        var endTime = document.getElementById('eventEndTime');
        var dayModal = document.getElementById('dayDetailModal');
        var dayTitle = document.getElementById('dayDetailTitle');
        var dayContent = document.getElementById('dayDetailContent');
        var closeDay = document.getElementById('closeDayDetail');

        function updateGroupField() {
            var showGroup = eventType.value === 'group';
            groupField.classList.toggle('active', showGroup);
            if (groupSelect) groupSelect.required = showGroup;
        }
        function openModal() {
            modal.classList.add('active');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            if (!eventDate.value) eventDate.value = studentCalendarConfig.monthStart;
            if (!startTime.value) startTime.value = '09:00';
            if (!endTime.value) endTime.value = '10:00';
            document.getElementById('eventName').focus();
        }
        function closeModal() {
            modal.classList.remove('active');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        }
        openBtn.addEventListener('click', openModal);
        closeBtn.addEventListener('click', closeModal);
        cancelBtn.addEventListener('click', closeModal);
        eventType.addEventListener('change', updateGroupField);
        document.querySelectorAll('.day[data-date]').forEach(function (dayBox) {
            dayBox.addEventListener('click', function () {
                dayTitle.textContent = this.getAttribute('data-date-label');
                var events = this.querySelectorAll('.calendar-event');
                var deadlines = this.querySelectorAll('.task-deadline');
                dayContent.innerHTML = '';
                if (!events.length && !deadlines.length) {
                    var empty = document.createElement('div');
                    empty.className = 'no-events-message';
                    empty.textContent = 'No event or task deadline';
                    dayContent.appendChild(empty);
                } else {
                    var list = document.createElement('div');
                    list.className = 'day-event-list';
                    events.forEach(function (eventEl) {
                        var item = document.createElement('div');
                        item.className = 'day-event-detail ' + eventEl.dataset.type;
                        var heading = document.createElement('h3');
                        heading.textContent = eventEl.dataset.name;
                        var meta = document.createElement('div');
                        meta.className = 'day-event-detail-meta';
                        meta.textContent = eventEl.dataset.start + ' to ' + eventEl.dataset.end + ' · ' +
                            (eventEl.dataset.type === 'group' ? 'Group: ' + eventEl.dataset.group : 'Personal');
                        item.appendChild(heading);
                        item.appendChild(meta);
                        if (eventEl.dataset.description) {
                            var desc = document.createElement('p');
                            desc.textContent = eventEl.dataset.description;
                            item.appendChild(desc);
                        }
                        list.appendChild(item);
                    });
                    deadlines.forEach(function (deadlineEl) {
                        var item = document.createElement('div');
                        item.className = 'day-event-detail';
                        item.style.borderLeftColor = deadlineEl.dataset.priority === 'High'
                            ? '#d93025'
                            : (deadlineEl.dataset.priority === 'Medium' ? '#e0a030' : '#2e9d4d');
                        var heading = document.createElement('h3');
                        heading.textContent = deadlineEl.dataset.name;
                        var meta = document.createElement('div');
                        meta.className = 'day-event-detail-meta';
                        meta.textContent = 'Task deadline'
                            + (deadlineEl.dataset.time ? ' at ' + deadlineEl.dataset.time : '')
                            + ' · ' + deadlineEl.dataset.priority + ' priority'
                            + ' · ' + deadlineEl.dataset.group;
                        item.appendChild(heading);
                        item.appendChild(meta);
                        if (deadlineEl.dataset.description) {
                            var desc = document.createElement('p');
                            desc.textContent = deadlineEl.dataset.description;
                            item.appendChild(desc);
                        }
                        list.appendChild(item);
                    });
                    dayContent.appendChild(list);
                }
                dayModal.classList.add('active');
                dayModal.setAttribute('aria-hidden','false');
                document.body.style.overflow = 'hidden';
            });
        });
        function closeDayModal() {
            dayModal.classList.remove('active');
            dayModal.setAttribute('aria-hidden','true');
            document.body.style.overflow = '';
        }
        closeDay.addEventListener('click', closeDayModal);
        dayModal.addEventListener('click', function(e) { if (e.target === dayModal) closeDayModal(); });
        modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal.classList.contains('active')) closeModal();
            if (e.key === 'Escape' && dayModal.classList.contains('active')) closeDayModal(); });
        document.getElementById('eventForm').addEventListener('submit', function (e) {
            if (endTime.value <= startTime.value) {
                e.preventDefault();
                alert('End time must be after start time.');
                endTime.focus();
            }
        });
        updateGroupField();
    })();
