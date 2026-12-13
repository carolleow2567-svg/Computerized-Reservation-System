(() => {
    'use strict';

    const config = window.SEAT_INVENTORY_CONFIG || {};
    const getElement = (id) => document.getElementById(id);

    const elements = {
        train: getElement('trainSelect'),
        schedule: getElement('scheduleSelect'),
        from: getElement('fromSelect'),
        to: getElement('toSelect'),
        class: getElement('classSelect'),
        coach: getElement('coachSelect'),
        status: getElement('statusSelect'),
        search: getElement('seatSearch'),
        tabs: getElement('coachTabs'),
        map: getElement('seatMap'),
        info: getElement('seatInfo'),
        actions: getElement('seatActions'),
        table: getElement('coachTable'),
        seatTable: getElement('seatTable'),
        seatTableCount: getElement('seatTableCount'),
        seatTablePageInfo: getElement('seatTablePageInfo'),
        seatTablePaginationButtons: getElement('seatTablePaginationButtons'),
        seatTablePrev: getElement('seatTablePrev'),
        seatTableNext: getElement('seatTableNext'),
        message: getElement('inventoryMessage'),
        route: getElement('routeNote'),
    };

    if (!elements.schedule) {
        return;
    }

    let seats = [];
    let coaches = [];
    let classes = [];
    let activeCoachId = 0;
    let selectedSeatId = 0;
    let seatTablePage = 1;
    let seatTableSort = { key: 'seat', direction: 'asc' };
    const seatTablePageSize = 10;

    const buildUrl = (params) => {
        return config.api + '?' + new URLSearchParams(params);
    };

    async function request(url, options = {}) {
        const response = await fetch(url, {
            credentials: 'same-origin',
            ...options,
        });

        const data = await response.json();

        if (!response.ok || !data.success) {
            throw new Error(data.message || 'Request failed.');
        }

        return data;
    }

    function showMessage(message, isError = false) {
        elements.message.textContent = message || '';
        elements.message.classList.toggle('is-error', isError);
    }

    async function loadStops() {
        const data = await request(buildUrl({
            action: 'options',
            schedule_id: elements.schedule.value,
        }));

        elements.from.replaceChildren();
        elements.to.replaceChildren();

        data.stops.forEach((stop, index) => {
            const isFirst = index === 0;
            const isLast = index === data.stops.length - 1;

            elements.from.add(new Option(
                stop.station_name,
                stop.station_id,
                isFirst,
                isFirst
            ));

            elements.to.add(new Option(
                stop.station_name,
                stop.station_id,
                isLast,
                isLast
            ));
        });

        classes = data.classes || [];

        const previousClass = elements.class.value;
        elements.class.replaceChildren(new Option('All', ''));

        classes.forEach((className) => {
            elements.class.add(new Option(className, className));
        });

        if (classes.includes(previousClass)) {
            elements.class.value = previousClass;
        }

        const previousCoach = elements.coach.value;
        elements.coach.replaceChildren(new Option('All', ''));

        (data.coaches || []).forEach((coach) => {
            elements.coach.add(new Option(
                coach.coach_code,
                coach.coach_id
            ));
        });

        const coachStillExists = (data.coaches || []).some((coach) => {
            return String(coach.coach_id) === previousCoach;
        });

        if (coachStillExists) {
            elements.coach.value = previousCoach;
        }

        updateRouteLabel();
    }

    function shortClass(name) {
        return String(name || '').replace(/^ETS\s+/i, '');
    }

    function updateRouteLabel() {
        const trainNumber = (elements.train.selectedOptions[0]?.textContent || '')
            .split('·')[0].trim();
        const activeCoach = coaches.find((coach) => {
            return Number(coach.coach_id) === activeCoachId;
        });
        const scheduleOption = elements.schedule.selectedOptions[0];
        const dateText = scheduleOption?.dataset.date || '';
        const fromName = elements.from.selectedOptions[0]?.textContent.trim();
        const toName = elements.to.selectedOptions[0]?.textContent.trim();

        elements.route.replaceChildren();
        const strong = (text) => {
            const node = document.createElement('strong');
            node.textContent = text;
            return node;
        };
        elements.route.append(
            'Viewing ',
            strong((trainNumber + ' ' + (activeCoach ? activeCoach.class_name : '')).trim()),
            (dateText ? ' · ' + dateText : '') + ' · segment ',
            strong(fromName + ' → ' + toName)
        );
    }

    function getVisibleSeats() {
        const selectedStatus = elements.status.value;
        const searchTerm = elements.search.value.trim().toLowerCase();

        return seats.filter((seat) => {
            const matchesStatus = (
                !selectedStatus
                || seat.seat_status === selectedStatus
            );

            const matchesSearch = (
                !searchTerm
                || seat.seat_number.toLowerCase().includes(searchTerm)
                || seat.coach_code.toLowerCase().includes(searchTerm)
            );

            return matchesStatus && matchesSearch;
        });
    }

    function createSeatButton(seat) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = (
            'inventory-seat '
            + seat.seat_status
            + (
                Number(seat.seat_id) === selectedSeatId
                    ? ' selected'
                    : ''
            )
        );
        button.textContent = seat.seat_number;
        button.title = (
            seat.coach_code
            + ' '
            + seat.seat_number
            + ' — '
            + seat.seat_status
        );
        button.setAttribute(
            'aria-label',
            'Seat ' + seat.seat_number + ', ' + seat.seat_status
        );

        button.addEventListener('click', () => {
            selectedSeatId = Number(seat.seat_id);
            render();
        });

        return button;
    }

    function renderSeatRow(rowNumber, rowSeats) {
        const row = document.createElement('div');
        row.className = 'inventory-seat-row';

        ['A', 'B'].forEach((letter) => {
            const seat = rowSeats.find((item) => {
                return item.seat_number.toUpperCase() === rowNumber + letter;
            });

            if (seat) {
                row.append(createSeatButton(seat));
            } else {
                const emptySeat = document.createElement('span');
                emptySeat.className = 'inventory-seat-empty';
                row.append(emptySeat);
            }
        });

        const aisle = document.createElement('span');
        aisle.className = 'inventory-aisle';
        aisle.textContent = rowNumber;
        aisle.setAttribute('aria-label', 'Row ' + rowNumber);
        row.append(aisle);

        ['C', 'D'].forEach((letter) => {
            const seat = rowSeats.find((item) => {
                return item.seat_number.toUpperCase() === rowNumber + letter;
            });

            if (seat) {
                row.append(createSeatButton(seat));
            } else {
                const emptySeat = document.createElement('span');
                emptySeat.className = 'inventory-seat-empty';
                row.append(emptySeat);
            }
        });

        return row;
    }

    function renderSeatMap(visibleSeats) {
        elements.map.replaceChildren();

        const activeCoach = coaches.find((coach) => {
            return Number(coach.coach_id) === activeCoachId;
        });

        if (!activeCoach) {
            elements.map.textContent = 'No coaches available.';
            return;
        }

        const heading = document.createElement('div');
        heading.className = 'inventory-coach-end';
        heading.textContent = '← Rear | Coach ' + activeCoach.coach_code + ' | Front →';
        elements.map.append(heading);

        const columns = document.createElement('div');
        columns.className = 'inventory-seat-row inventory-columns';
        ['A', 'B', '', 'C', 'D'].forEach((letter) => {
            const cell = document.createElement('span');
            cell.className = letter ? 'inventory-column' : 'inventory-aisle';
            cell.textContent = letter;
            columns.append(cell);
        });
        elements.map.append(columns);

        const coachSeats = visibleSeats.filter((seat) => {
            return Number(seat.coach_id) === activeCoachId;
        });

        const rows = {};

        coachSeats.forEach((seat) => {
            const match = seat.seat_number.match(/^([0-9]+)([A-D])$/i);

            if (!match) {
                return;
            }

            const rowNumber = match[1];

            if (!rows[rowNumber]) {
                rows[rowNumber] = [];
            }

            rows[rowNumber].push(seat);
        });

        Object.keys(rows)
            .sort((first, second) => Number(first) - Number(second))
            .forEach((rowNumber) => {
                elements.map.append(
                    renderSeatRow(rowNumber, rows[rowNumber])
                );
            });

    }

    function renderSeatDetails() {
        const selectedSeat = seats.find((seat) => {
            return Number(seat.seat_id) === selectedSeatId;
        });

        elements.info.replaceChildren();
        elements.actions.replaceChildren();

        if (!selectedSeat) {
            elements.info.textContent = 'No seat selected';
            elements.info.classList.add('is-empty');
            return;
        }

        elements.info.classList.remove('is-empty');

        const heading = document.createElement('strong');
        heading.textContent = (
            selectedSeat.coach_code
            + ' · Seat '
            + selectedSeat.seat_number
        );
        elements.info.append(heading);

        [
            ['Class', selectedSeat.class_name],
            ['Status', selectedSeat.seat_status],
        ].forEach(([label, value]) => {
            const paragraph = document.createElement('p');
            paragraph.textContent = label + ': ' + value;
            elements.info.append(paragraph);
        });

        if (['occupied', 'reserved'].includes(selectedSeat.seat_status)) {
            const note = document.createElement('p');
            note.className = 'inventory-readonly-note';
            note.textContent = (
                'This status is derived from an active booking or seat hold '
                + 'and cannot be changed manually.'
            );
            elements.actions.append(note);
            return;
        }

        ['available', 'unavailable'].forEach((status) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = status === 'available'
                ? 'btn-primary'
                : 'btn-deactivate';
            button.textContent = status === 'available'
                ? 'Mark available'
                : 'Mark unavailable';
            button.disabled = status === selectedSeat.seat_status;

            button.addEventListener('click', () => {
                updateSeatStatus(selectedSeat.seat_id, status);
            });

            elements.actions.append(button);
        });
    }

    function renderCoachTable() {
        elements.table.replaceChildren();

        if (!coaches.length) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');

            cell.colSpan = 5;
            cell.className = 'empty';
            cell.textContent = 'No coaches found.';

            row.append(cell);
            elements.table.append(row);
            return;
        }

        coaches.forEach((coach) => {
            const row = document.createElement('tr');

            [
                coach.coach_code,
                coach.class_name,
                coach.total_rows,
                coach.seat_count,
            ].forEach((value) => {
                const cell = document.createElement('td');
                cell.textContent = value;
                row.append(cell);
            });

            const actionCell = document.createElement('td');
            const editButton = document.createElement('button');

            editButton.type = 'button';
            editButton.className = 'btn-edit';
            editButton.textContent = 'Edit';
            editButton.addEventListener('click', () => editCoach(coach));

            actionCell.append(editButton);
            row.append(actionCell);
            elements.table.append(row);
        });
    }

    function renderSeatTable(visibleSeats) {
        if (!elements.seatTable) {
            return;
        }

        const statusOrder = {
            available: 1,
            occupied: 2,
            reserved: 3,
            unavailable: 4,
        };

        const sortedSeats = [...visibleSeats].sort((first, second) => {
            let comparison = 0;

            if (seatTableSort.key === 'coach') {
                comparison = String(first.coach_code).localeCompare(
                    String(second.coach_code),
                    undefined,
                    { numeric: true, sensitivity: 'base' }
                );
            } else if (seatTableSort.key === 'status') {
                comparison = (statusOrder[first.seat_status] || 99)
                    - (statusOrder[second.seat_status] || 99);
            } else {
                comparison = String(first.seat_number).localeCompare(
                    String(second.seat_number),
                    undefined,
                    { numeric: true, sensitivity: 'base' }
                );
            }

            if (comparison === 0) {
                comparison = String(first.coach_code).localeCompare(
                    String(second.coach_code),
                    undefined,
                    { numeric: true, sensitivity: 'base' }
                );
            }

            return seatTableSort.direction === 'asc' ? comparison : -comparison;
        });

        const pageCount = Math.max(1, Math.ceil(sortedSeats.length / seatTablePageSize));
        seatTablePage = Math.min(Math.max(1, seatTablePage), pageCount);

        const start = (seatTablePage - 1) * seatTablePageSize;
        const pageSeats = sortedSeats.slice(start, start + seatTablePageSize);
        const trainLabel = (
            elements.train.selectedOptions[0]?.textContent || ''
        ).split('·')[0].trim() || '—';
        const scheduleLabel = (
            elements.schedule.selectedOptions[0]?.dataset.date || ''
        ) || '—';

        elements.seatTable.replaceChildren();
        elements.seatTableCount.textContent = (
            sortedSeats.length + ' seat(s) match the filters'
        );

        if (!pageSeats.length) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 7;
            cell.className = 'empty';
            cell.textContent = 'No seats match the current filters.';
            row.append(cell);
            elements.seatTable.append(row);
        } else {
            pageSeats.forEach((seat) => {
                const row = document.createElement('tr');

                [
                    { value: seat.seat_number, className: 'b' },
                    { value: seat.coach_code },
                    { value: seat.class_name },
                    { value: trainLabel },
                    { value: scheduleLabel },
                ].forEach((item) => {
                    const cell = document.createElement('td');
                    cell.textContent = item.value;
                    if (item.className) {
                        cell.className = item.className;
                    }
                    row.append(cell);
                });

                const statusCell = document.createElement('td');
                const statusTag = document.createElement('span');
                statusTag.className = 'inventory-seat-status ' + seat.seat_status;
                statusTag.textContent = (
                    seat.seat_status.charAt(0).toUpperCase()
                    + seat.seat_status.slice(1)
                );
                statusCell.append(statusTag);
                row.append(statusCell);

                const actionCell = document.createElement('td');
                const viewButton = document.createElement('button');
                viewButton.type = 'button';
                viewButton.className = 'btn-view';
                viewButton.textContent = 'View';
                viewButton.setAttribute(
                    'aria-label',
                    'View seat ' + seat.coach_code + ' ' + seat.seat_number
                );
                viewButton.addEventListener('click', () => {
                    activeCoachId = Number(seat.coach_id);
                    selectedSeatId = Number(seat.seat_id);
                    render();
                    updateRouteLabel();
                    elements.info.scrollIntoView({
                        behavior: 'smooth',
                        block: 'nearest',
                    });
                });
                actionCell.append(viewButton);
                row.append(actionCell);

                elements.seatTable.append(row);
            });
        }

        elements.seatTablePageInfo.textContent = (
            'Page ' + seatTablePage + ' of ' + pageCount
        );
        elements.seatTablePrev.disabled = seatTablePage <= 1;
        elements.seatTableNext.disabled = seatTablePage >= pageCount;

        elements.seatTablePaginationButtons
            .querySelectorAll('[data-seat-page]')
            .forEach((button) => button.remove());

        const pageButtons = [];
        const maxButtons = 6;
        const firstPage = Math.max(
            1,
            Math.min(
                seatTablePage - Math.floor(maxButtons / 2),
                pageCount - maxButtons + 1
            )
        );
        const lastPage = Math.min(pageCount, firstPage + maxButtons - 1);

        for (let number = firstPage; number <= lastPage; number++) {
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.seatPage = String(number);
            button.textContent = String(number);
            button.setAttribute('aria-label', 'Page ' + number);
            button.setAttribute('aria-current', number === seatTablePage ? 'page' : 'false');
            if (number === seatTablePage) {
                button.className = 'active';
            }
            button.addEventListener('click', () => {
                seatTablePage = number;
                render();
            });
            pageButtons.push(button);
        }

        pageButtons.forEach((button) => {
            elements.seatTablePaginationButtons.insertBefore(
                button,
                elements.seatTableNext
            );
        });

        document.querySelectorAll('[data-seat-sort]').forEach((button) => {
            const isActive = button.dataset.seatSort === seatTableSort.key;
            const indicator = button.querySelector('span');
            if (indicator) {
                indicator.textContent = isActive
                    ? (seatTableSort.direction === 'asc' ? ' ↑' : ' ↓')
                    : '';
            }
            button.setAttribute(
                'aria-sort',
                isActive
                    ? (seatTableSort.direction === 'asc' ? 'ascending' : 'descending')
                    : 'none'
            );
        });
    }

    function render() {
        const visibleSeats = getVisibleSeats();
        const counts = {
            total: visibleSeats.length,
            available: 0,
            occupied: 0,
            reserved: 0,
            unavailable: 0,
        };

        visibleSeats.forEach((seat) => {
            counts[seat.seat_status]++;
        });

        Object.keys(counts).forEach((key) => {
            getElement(key).textContent = counts[key];
        });

        const coachCount = new Set(visibleSeats.map((seat) => seat.coach_id)).size;
        getElement('totalNote').textContent = coachCount + ' coach(es) in view';
        getElement('occupancyNote').textContent = (
            counts.total ? Math.round(counts.occupied * 100 / counts.total) : 0
        ) + '% occupancy';

        elements.tabs.replaceChildren();

        coaches.forEach((coach) => {
            const button = document.createElement('button');
            const isActive = Number(coach.coach_id) === activeCoachId;

            button.type = 'button';
            button.className = 'inventory-tab' + (isActive ? ' active' : '');
            button.textContent = 'Coach ' + coach.coach_code + ' · ' + shortClass(coach.class_name);

            button.addEventListener('click', () => {
                activeCoachId = Number(coach.coach_id);
                selectedSeatId = 0;
                render();
                updateRouteLabel();
            });

            elements.tabs.append(button);
        });

        renderSeatMap(visibleSeats);
        renderSeatDetails();
        renderCoachTable();
        renderSeatTable(visibleSeats);
    }

    async function loadInventory() {
        try {
            showMessage('Loading seat inventory…');

            const data = await request(buildUrl({
                action: 'inventory',
                schedule_id: elements.schedule.value,
                from_station_id: elements.from.value,
                to_station_id: elements.to.value,
                class_name: elements.class.value,
                coach_id: elements.coach.value,
            }));

            seats = data.seats;
            coaches = data.coaches;
            classes = data.classes || classes;

            const activeCoachExists = coaches.some((coach) => {
                return Number(coach.coach_id) === activeCoachId;
            });

            if (!activeCoachExists) {
                activeCoachId = Number(coaches[0]?.coach_id || 0);
            }

            const selectedSeatExists = seats.some((seat) => {
                return Number(seat.seat_id) === selectedSeatId;
            });

            if (!selectedSeatExists) {
                selectedSeatId = 0;
            }

            render();

            showMessage(
                seats.length
                    ? ''
                    : 'No seats match the selected filters.'
            );

            updateRouteLabel();
        } catch (error) {
            seats = [];
            coaches = [];

            render();
            showMessage(error.message, true);
        }
    }

    async function postAction(data) {
        return request(config.api, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
            },
            body: new URLSearchParams({
                ...data,
                csrf_token: config.csrfToken,
            }),
        });
    }

    async function updateSeatStatus(seatId, status) {
        try {
            const data = await postAction({
                action: 'update_status',
                seat_id: seatId,
                status,
            });

            showMessage(data.message);
            await loadInventory();
        } catch (error) {
            showMessage(error.message, true);
        }
    }

    function chooseClass(currentClass = '') {
        if (!classes.length) {
            showMessage('No train classes are configured for this train.', true);
            return null;
        }

        const selectedClass = prompt(
            'Class (' + classes.join(', ') + '):',
            currentClass || classes[0]
        );

        if (selectedClass === null) {
            return null;
        }

        if (!classes.includes(selectedClass.trim())) {
            showMessage('Choose a configured train class.', true);
            return null;
        }

        return selectedClass.trim();
    }

    async function addCoach() {
        const coachCode = prompt('Enter coach code (e.g. G2):');

        if (coachCode === null || !coachCode.trim()) {
            return;
        }

        const className = chooseClass();

        if (!className) {
            return;
        }

        const totalRows = Number(
            prompt('Number of seat rows (1–20):', '12')
        );

        if (
            !Number.isInteger(totalRows)
            || totalRows < 1
            || totalRows > 20
        ) {
            showMessage('Enter a whole number from 1 to 20.', true);
            return;
        }

        try {
            const data = await postAction({
                action: 'add_coach',
                train_id: config.trainId,
                coach_code: coachCode.trim(),
                class_name: className,
                total_rows: totalRows,
            });

            showMessage(data.message);
            await loadStops();
            await loadInventory();
        } catch (error) {
            showMessage(error.message, true);
        }
    }

    async function editCoach(coach) {
        const coachCode = prompt('Coach code:', coach.coach_code);

        if (coachCode === null || !coachCode.trim()) {
            return;
        }

        const className = chooseClass(coach.class_name);

        if (!className) {
            return;
        }

        try {
            const data = await postAction({
                action: 'edit_coach',
                train_id: config.trainId,
                coach_id: coach.coach_id,
                coach_code: coachCode.trim(),
                class_name: className,
            });

            showMessage(data.message);
            await loadStops();
            await loadInventory();
        } catch (error) {
            showMessage(error.message, true);
        }
    }

    function filterSchedulesByTrain() {
        const trainId = elements.train.value;
        let firstAvailableSchedule = '';

        Array.from(elements.schedule.options).forEach((option) => {
            option.hidden = option.dataset.train !== trainId;

            if (!option.hidden && !firstAvailableSchedule) {
                firstAvailableSchedule = option.value;
            }
        });

        if (elements.schedule.selectedOptions[0]?.hidden) {
            elements.schedule.value = firstAvailableSchedule;
        }

        config.trainId = Number(trainId);
    }

    elements.train.addEventListener('change', async () => {
        filterSchedulesByTrain();

        elements.coach.value = '';
        activeCoachId = 0;
        selectedSeatId = 0;

        await loadStops();
        await loadInventory();
    });

    elements.schedule.addEventListener('change', async () => {
        config.trainId = Number(
            elements.schedule.selectedOptions[0].dataset.train
        );

        elements.coach.value = '';
        activeCoachId = 0;
        selectedSeatId = 0;

        await loadStops();
        await loadInventory();
    });

    [
        elements.from,
        elements.to,
        elements.class,
        elements.coach,
    ].forEach((element) => {
        element.addEventListener('change', () => {
            selectedSeatId = 0;
            loadInventory();
        });
    });

    elements.status.addEventListener('change', () => {
        seatTablePage = 1;
        render();
    });
    elements.search.addEventListener('input', () => {
        seatTablePage = 1;
        render();
    });

    document.querySelectorAll('[data-seat-sort]').forEach((button) => {
        button.addEventListener('click', () => {
            const key = button.dataset.seatSort;
            if (seatTableSort.key === key) {
                seatTableSort.direction = seatTableSort.direction === 'asc' ? 'desc' : 'asc';
            } else {
                seatTableSort = { key, direction: 'asc' };
            }
            seatTablePage = 1;
            render();
        });
    });

    elements.seatTablePrev?.addEventListener('click', () => {
        seatTablePage = Math.max(1, seatTablePage - 1);
        render();
    });

    elements.seatTableNext?.addEventListener('click', () => {
        seatTablePage++;
        render();
    });

    getElement('resetFiltersBtn')?.addEventListener('click', () => {
        elements.class.value = '';
        elements.coach.value = '';
        elements.status.value = '';
        elements.search.value = '';
        elements.from.selectedIndex = 0;
        elements.to.selectedIndex = elements.to.options.length - 1;

        selectedSeatId = 0;
        seatTablePage = 1;
        loadInventory();
    });

    getElement('addCoachBtn')?.addEventListener('click', addCoach);
    getElement('addCoachTableBtn')?.addEventListener('click', addCoach);

    (async () => {
        filterSchedulesByTrain();
        await loadStops();
        await loadInventory();
    })();
})();
