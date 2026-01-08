<x-cleopatra-layout>
    <div class="flex justify-between items-center mb-6">
        <h1 class="h5">Users</h1>
        <a href="{{ route('admin.users.create') }}" class="px-4 py-2 bg-indigo-600 text-white rounded hover:bg-indigo-700 transition">
            <i class="fad fa-plus mr-2"></i> Add User
        </a>
    </div>

    @if(session('success'))
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-6">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-6">
            {{ session('error') }}
        </div>
    @endif

    <div class="card">
        <div class="card-header">All Users</div>
        <table class="table-auto w-full text-left">
            <thead>
                <tr>
                    <th class="px-4 py-2 border-r">ID</th>
                    <th class="px-4 py-2 border-r">Name</th>
                    <th class="px-4 py-2 border-r">Email</th>
                    <th class="px-4 py-2 border-r">Role</th>
                    <th class="px-4 py-2 border-r">Joined</th>
                    <th class="px-4 py-2">Actions</th>
                </tr>
            </thead>
            <tbody class="text-gray-600">
                @foreach($users as $user)
                <tr>
                    <td class="border border-l-0 px-4 py-2">{{ $user->id }}</td>
                    <td class="border border-l-0 px-4 py-2 font-bold">{{ $user->name }}</td>
                    <td class="border border-l-0 px-4 py-2">{{ $user->email }}</td>
                    <td class="border border-l-0 px-4 py-2">
                        <span class="px-2 py-1 rounded text-xs {{ $user->role == 'admin' ? 'bg-purple-200 text-purple-800' : 'bg-blue-200 text-blue-800' }}">
                            {{ ucfirst($user->role) }}
                        </span>
                    </td>
                    <td class="border border-l-0 px-4 py-2">{{ $user->created_at->format('d M Y') }}</td>
                    <td class="border border-l-0 border-r-0 px-4 py-2">
                        <a href="{{ route('admin.users.edit', $user->id) }}" class="text-indigo-600 hover:text-indigo-800 mr-2"><i class="fad fa-edit"></i></a>
                        @if($user->id !== auth()->id())
                        <form action="{{ route('admin.users.destroy', $user->id) }}" method="POST" class="inline-block" onsubmit="return confirm('Are you sure?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-600 hover:text-red-800"><i class="fad fa-trash"></i></button>
                        </form>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        <div class="p-4">
            {{ $users->links() }}
        </div>
    </div>
</x-cleopatra-layout>
