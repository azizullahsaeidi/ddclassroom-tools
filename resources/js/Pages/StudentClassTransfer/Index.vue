<template>
    <Head title="Student Transfer" />
    <AuthenticatedLayout>
        <div class="space-y-6 rounded-lg border bg-white p-6">
            <div>
                <h2 class="text-lg font-semibold">
                    Student Transfer
                </h2>
                <p class="mt-2 text-sm text-gray-600">
                    Move one student to a higher, lower, or same-grade class in the same country. Passing exams and an empty destination are not required for a transfer.
                </p>
                <Link href="/student-class-promotion" class="mt-2 inline-block text-sm text-indigo-600">
                    Class promotion
                </Link>
            </div>
            <form @submit.prevent="searchStudent" class="flex flex-wrap items-end gap-3">
                <div class="grow">
                    <label for="student-search" class="block text-sm font-medium">
                        Student ID number or email address
                    </label>
                    <input id="student-search" v-model="search" type="text" :disabled="saving" class="mt-2 w-full rounded-md border-gray-300" placeholder="Enter the full ID number or email" />
                    <p class="text-sm text-red-600">
                        {{ errors.search }}
                    </p>
                </div>
                <button :disabled="saving || loading || !search.trim()" class="rounded-md bg-indigo-600 px-4 py-2 text-white disabled:opacity-50">
                    {{ loading ? 'Searching…' : 'Search' }}
                </button>
            </form>
            <div v-if="props.search && !loading" class="overflow-x-auto">
                <p v-if="!matches.length" class="text-sm text-gray-600">
                    No students found. Enter the complete ID number or email address.
                </p>
                <table v-else class="w-full text-left text-sm">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="p-3">
                                ID
                            </th>
                            <th class="p-3">
                                Student
                            </th>
                            <th class="p-3">
                                Email
                            </th>
                            <th class="p-3">
                                Current class
                            </th>
                            <th class="p-3">
                                Details
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="match in matches" :key="match.id" class="border-b">
                            <td class="p-3">
                                {{ match.id_number || match.id }}
                            </td>
                            <td class="p-3">
                                {{ studentName(match) }}
                            </td>
                            <td class="p-3">
                                {{ match.email || '—' }}
                            </td>
                            <td class="p-3">
                                {{ match.sub_grade?.full_name || 'No class assigned' }}
                            </td>
                            <td class="p-3">
                                <button type="button" :disabled="saving || loading" @click="selectStudent(match.id)" class="text-indigo-600">
                                    View details
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="student && !loading" class="space-y-5">
                <div class="rounded-lg bg-gray-50 p-4">
                    <h3 class="font-semibold">
                        {{ studentName(student) }}
                    </h3>
                    <p>
                        ID: {{ student.id_number || student.id }} · Email: {{ student.email || '—' }}
                    </p>
                    <p>
                        Current class:
                        <strong>
                            {{ student.current_class?.full_name || 'No class assigned' }}
                        </strong>
                    </p>
                    <p>
                        Country: {{ student.current_class?.country?.name || 'Not assigned' }} · Status: {{ student.is_active ? 'Active' : 'Inactive' }}
                    </p>
                </div>
                <div class="grid gap-5 lg:grid-cols-2">
                    <div class="overflow-x-auto">
                        <h3 class="mb-2 font-semibold">
                            Enrollment history
                        </h3>
                        <table class="w-full text-left text-sm">
                            <thead class="bg-gray-100">
                                <tr>
                                    <th class="p-2">
                                        Year
                                    </th>
                                    <th class="p-2">
                                        Class
                                    </th>
                                    <th class="p-2">
                                        Status / Note
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(enrollment, index) in enrollments" :key="index" class="border-b">
                                    <td class="p-2">
                                        {{ enrollment.year }}
                                    </td>
                                    <td class="p-2">
                                        {{ enrollment.full_name }}
                                    </td>
                                    <td class="p-2">
                                        {{ enrollment.is_active ? 'Active' : 'Inactive' }}
                                        <p class="whitespace-pre-line text-gray-600">
                                            {{ enrollment.note }}
                                        </p>
                                    </td>
                                </tr>
                                <tr v-if="!enrollments.length">
                                    <td colspan="3" class="p-2">
                                        No enrollment records.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="overflow-x-auto">
                        <h3 class="mb-2 font-semibold">
                            Exam results
                        </h3>
                        <table class="w-full text-left text-sm">
                            <thead class="bg-gray-100">
                                <tr>
                                    <th class="p-2">
                                        Year
                                    </th>
                                    <th class="p-2">
                                        Class
                                    </th>
                                    <th class="p-2">
                                        Result
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(result, index) in results" :key="index" class="border-b">
                                    <td class="p-2">
                                        {{ result.year }}
                                    </td>
                                    <td class="p-2">
                                        {{ result.full_name }}
                                    </td>
                                    <td class="p-2">
                                        {{ result.result_name || 'No final result' }} · {{ result.percentage ?? '—' }}%
                                    </td>
                                </tr>
                                <tr v-if="!results.length">
                                    <td colspan="3" class="p-2">
                                        No exam results.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <form @submit.prevent="transferStudent" class="space-y-4 border-t pt-5">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="transfer-class" class="block text-sm font-medium">
                                Destination class
                            </label>
                            <select id="transfer-class" v-model="form.to_sub_grade_id" :disabled="saving" class="mt-2 w-full rounded-md border-gray-300">
                                <option value="">
                                    Select a class
                                </option>
                                <option v-for="grade in classes" :key="grade.id" :value="grade.id">
                                    {{ grade.full_name }}
                                </option>
                            </select>
                            <p v-if="!classes.length" class="text-sm text-gray-600">
                                No other active classes in this country.
                            </p>
                            <p class="text-sm text-red-600">
                                {{ errors.to_sub_grade_id }}
                            </p>
                        </div>
                        <div>
                            <label for="transfer-year" class="block text-sm font-medium">
                                Enrollment year
                            </label>
                            <select id="transfer-year" v-model="form.year" :disabled="saving" class="mt-2 w-full rounded-md border-gray-300">
                                <option value="">
                                    Select a year
                                </option>
                                <option v-for="year in years" :key="year.id" :value="year.name">
                                    {{ year.name }}
                                </option>
                            </select>
                            <p class="text-sm text-red-600">
                                {{ errors.year }}
                            </p>
                        </div>
                    </div>
                    <div>
                        <label for="transfer-reason" class="block text-sm font-medium">
                            Reason for transfer
                        </label>
                        <textarea id="transfer-reason" v-model="form.reason" :disabled="saving" maxlength="120" class="mt-2 w-full rounded-md border-gray-300">
                        </textarea>
                        <p class="text-sm text-red-600">
                            {{ errors.reason }}
                        </p>
                    </div>
                    <div v-if="destination" class="rounded-lg border border-amber-200 bg-amber-50 p-4">
                        <p>
                            <strong>
                                {{ student.current_class?.full_name }} → {{ destination.full_name }}
                            </strong>
                        </p>
                        <p>
                            {{ direction }} · Enrollment year: {{ form.year || 'Choose a year' }}
                        </p>
                        <p class="mt-2 text-sm">
                            This changes the student’s current class. For the selected year, other class enrollments become inactive and the destination enrollment becomes active. Previous years, scores, and attendance records remain as recorded.
                        </p>
                    </div>
                    <p class="text-sm text-red-600">
                        {{ errors.student_id || errors.from_sub_grade_id }}
                    </p>
                    <button :disabled="saving || !student.is_active || !student.current_class || !destination || !form.year || !form.reason.trim()" class="rounded-md bg-indigo-600 px-4 py-2 font-semibold text-white disabled:opacity-50">
                        {{ saving ? 'Transferring…' : 'Review and transfer' }}
                    </button>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<script setup>
    import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
    import { Head, Link, router } from '@inertiajs/vue3';
    import { computed, reactive, ref } from 'vue';
    import Swal from 'sweetalert2';

    const props = defineProps(['search', 'matches', 'student', 'enrollments', 'results', 'classes', 'years', 'errors']);
    const search = ref(props.search || '');
    const loading = ref(false);
    const saving = ref(false);
    const form = reactive({
        to_sub_grade_id: '',
        year: '',
        reason: '',
    });
    const destination = computed(() => props.classes.find(grade => grade.id == form.to_sub_grade_id));
    const direction = computed(() => {
        const current = props.student?.current_class?.grade?.number;
        const next = destination.value?.grade?.number;
        if (next > current) {
            return 'Move to a higher grade';
        }
        if (next < current) {
            return 'Move to a lower grade';
        }
        return 'Move within the same grade';
    });

    function studentName(student) {
        return ((student.fa_name || student.name || '') + ' ' + (student.fa_last_name || student.last_name || '')).trim();
    }

    function loadStudent(studentId = null) {
        router.get(route('student-class-transfer.index'), { search: search.value.trim(), student_id: studentId }, {
            preserveState: true,
            onStart: () => { loading.value = true; },
            onSuccess: () => {
                form.to_sub_grade_id = '';
                form.year = '';
                form.reason = '';
            },
            onFinish: () => { loading.value = false; },
        });
    }
    function searchStudent() {
        if (!saving.value) {
            loadStudent();
        }
    }

    function selectStudent(id) {
        if (!saving.value) {
            loadStudent(id);
        }
    }


    async function transferStudent() {
        if (saving.value || !destination.value) {
            return;
        }
        saving.value = true;
        const data = { ...form, student_id: props.student.id, from_sub_grade_id: props.student.sub_grade_id };
        const confirmation = await Swal.fire({
            title: 'Confirm student transfer',
            text: `${studentName(props.student)}: ${props.student.current_class.full_name} → ${destination.value.full_name}. ${direction.value}. Year: ${form.year}. Reason: ${form.reason}`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Transfer student',
        });
        if (!confirmation.isConfirmed) {
            saving.value = false;
            return;
        }
        router.post(route('student-class-transfer.store'), data, {
            onSuccess: (page) => {
                form.to_sub_grade_id = '';
                form.year = '';
                form.reason = '';
                Swal.fire('Success', page.props.flash?.success || 'Student transferred successfully.', 'success');
            },
            onFinish: () => { saving.value = false; },
        });
    }
</script>
