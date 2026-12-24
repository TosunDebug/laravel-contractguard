<form action="{{ route('entries.store') }}" method="POST">
    @csrf
    <label>Title <input type="text" name="title" required></label>
    <button type="submit">Save</button>
</form>
