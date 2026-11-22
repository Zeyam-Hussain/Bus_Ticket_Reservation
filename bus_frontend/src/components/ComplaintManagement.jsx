import React, { useEffect, useState } from 'react';

const ComplaintManagement = ({ getHeaders }) => {
  const [data, setData] = useState({ data: [], kpis: {}, pagination: {} });
  const [filters, setFilters] = useState({ search: '', severity: '', verification_status: '', complaint_status: '' });
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState(null);
  const [loading, setLoading] = useState(false);

  const load = async () => {
    setLoading(true);
    try {
      const params = new URLSearchParams({ page, limit: 15 });
      Object.entries(filters).forEach(([key, value]) => value && params.set(key, value));
      const response = await fetch(`/api/admin/complaints.php?${params}`, { headers: getHeaders() });
      const json = await response.json();
      if (!response.ok || json.status !== 'success') throw new Error(json.message || 'Unable to load complaints.');
      setData(json);
    } catch (error) {
      window.alert(error.message);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => { load(); }, [page, filters]); // eslint-disable-line react-hooks/exhaustive-deps

  const openComplaint = async (id) => {
    const response = await fetch(`/api/admin/complaint_detail.php?id=${id}`, { headers: getHeaders() });
    const json = await response.json();
    if (response.ok && json.status === 'success') setSelected(json.data);
    else window.alert(json.message || 'Unable to load complaint details.');
  };

  const update = async (event) => {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const payload = {
      complaint_id: selected.complaint.complaint_id,
      complaint_status: form.get('complaint_status'),
      admin_priority: form.get('admin_priority'),
      assigned_admin_id: form.get('assigned_admin_id'),
      resolution_details: form.get('resolution_details'),
    };
    const response = await fetch('/api/admin/update_complaint.php', {
      method: 'PUT', headers: { ...getHeaders(), 'Content-Type': 'application/json' }, body: JSON.stringify(payload),
    });
    const json = await response.json();
    if (!response.ok || json.status !== 'success') return window.alert(json.message || 'Unable to update complaint.');
    setSelected(null);
    load();
  };

  const kpis = data.kpis || {};
  const cards = [
    ['Total Complaints', kpis.total], ['New', kpis.new_count], ['Under Review', kpis.under_review],
    ['Verified', kpis.verified], ['Unverified', kpis.unverified], ['Escalated', kpis.escalated], ['Resolved', kpis.resolved],
  ];

  return (
    <section>
      <div className="flex items-start justify-between gap-4 mb-6">
        <div><h2 className="text-3xl font-bold tracking-tight">Bus Environment Complaints</h2><p className="text-gray-500 mt-1">Review, verify, and resolve passenger incident reports.</p></div>
        <button type="button" onClick={load} className="px-4 py-2 rounded-lg border font-semibold" disabled={loading}>{loading ? 'Refreshing…' : 'Refresh'}</button>
      </div>
      <div className="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-7 gap-3 mb-6">
        {cards.map(([label, value]) => <div key={label} className="bg-white rounded-xl border p-4"><p className="text-xs text-gray-500">{label}</p><p className="text-2xl font-bold mt-1">{value ?? 0}</p></div>)}
      </div>
      <div className="bg-white border rounded-xl p-4 mb-4 grid grid-cols-1 md:grid-cols-4 gap-3">
        <input value={filters.search} onChange={(e) => { setPage(1); setFilters({ ...filters, search: e.target.value }); }} placeholder="Search reference, user, details" className="border rounded-lg px-3 py-2" />
        {[
          ['severity', ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL']],
          ['verification_status', ['VERIFIED', 'PARTIALLY_VERIFIED', 'UNVERIFIED', 'MISMATCH']],
          ['complaint_status', ['NEW', 'UNDER_REVIEW', 'VERIFIED', 'UNVERIFIED', 'ESCALATED', 'RESOLVED', 'REJECTED']],
        ].map(([key, values]) => <select key={key} value={filters[key]} onChange={(e) => { setPage(1); setFilters({ ...filters, [key]: e.target.value }); }} className="border rounded-lg px-3 py-2">
          <option value="">All {key.replace('_', ' ')}</option>{values.map((value) => <option key={value} value={value}>{value}</option>)}
        </select>)}
      </div>
      <div className="bg-white border rounded-xl overflow-x-auto">
        <table className="w-full text-sm"><thead className="bg-gray-50 text-left"><tr>{['Reference', 'User', 'Category', 'Incident', 'Route', 'Verification', 'Severity', 'Status', 'Submitted'].map((head) => <th key={head} className="px-4 py-3 whitespace-nowrap">{head}</th>)}</tr></thead>
          <tbody>{data.data.map((row) => <tr key={row.complaint_id} className="border-t hover:bg-gray-50 cursor-pointer" onClick={() => openComplaint(row.complaint_id)}>
            <td className="px-4 py-3 font-semibold">{row.complaint_reference}</td><td className="px-4 py-3">{row.full_name}<br /><span className="text-xs text-gray-400">#{row.user_id}</span></td>
            <td className="px-4 py-3">{row.complaint_type}</td><td className="px-4 py-3">{row.incident_date || '—'}</td><td className="px-4 py-3">{row.route || '—'}</td>
            <td className="px-4 py-3">{row.verification_status}</td><td className="px-4 py-3">{row.severity}</td><td className="px-4 py-3">{row.complaint_status}</td><td className="px-4 py-3 whitespace-nowrap">{new Date(row.submitted_at).toLocaleString()}</td>
          </tr>)}</tbody>
        </table>
        {!loading && data.data.length === 0 && <p className="p-8 text-center text-gray-500">No complaints match the current filters.</p>}
      </div>
      <div className="flex items-center justify-between mt-4"><span className="text-sm text-gray-500">Page {data.pagination.page || page} of {data.pagination.pages || 1}</span><div className="flex gap-2"><button type="button" className="border rounded px-3 py-1" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button><button type="button" className="border rounded px-3 py-1" disabled={page >= (data.pagination.pages || 1)} onClick={() => setPage(page + 1)}>Next</button></div></div>
      {selected && <div className="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4" onClick={() => setSelected(null)}>
        <div className="bg-white rounded-xl max-w-3xl w-full max-h-[90vh] overflow-y-auto p-6" onClick={(e) => e.stopPropagation()}>
          <div className="flex justify-between mb-4"><div><h3 className="text-2xl font-bold">{selected.complaint.complaint_reference}</h3><p className="text-gray-500">{selected.complaint.full_name} · {selected.complaint.email}</p></div><button type="button" onClick={() => setSelected(null)} className="text-xl">×</button></div>
          <div className="grid md:grid-cols-2 gap-3 text-sm mb-5"><p><b>Description:</b> {selected.complaint.description}</p><p><b>Categories:</b> {selected.complaint.categories}</p><p><b>Route:</b> {selected.complaint.route_source || selected.complaint.source_city || '—'} to {selected.complaint.route_destination || selected.complaint.destination_city || '—'}</p><p><b>Booking:</b> {selected.complaint.booking_id || 'Not provided'}</p><p><b>Verification:</b> {selected.complaint.verification_status}</p><p><b>Severity:</b> {selected.complaint.severity}</p></div>
          <form onSubmit={update} className="grid md:grid-cols-2 gap-3 border-t pt-4"><label className="text-sm">Status<select name="complaint_status" defaultValue={selected.complaint.complaint_status} className="block border rounded px-2 py-2 w-full mt-1">{['NEW', 'UNDER_REVIEW', 'VERIFIED', 'UNVERIFIED', 'ESCALATED', 'RESOLVED', 'REJECTED'].map((v) => <option key={v}>{v}</option>)}</select></label><label className="text-sm">Priority<select name="admin_priority" defaultValue={selected.complaint.admin_priority} className="block border rounded px-2 py-2 w-full mt-1">{['LOW', 'NORMAL', 'HIGH', 'URGENT'].map((v) => <option key={v}>{v}</option>)}</select></label><label className="text-sm md:col-span-2">Assign admin user ID<input name="assigned_admin_id" defaultValue={selected.complaint.assigned_admin_id || ''} type="number" className="block border rounded px-2 py-2 w-full mt-1" /></label><label className="text-sm md:col-span-2">Resolution or internal remarks<textarea name="resolution_details" defaultValue={selected.complaint.resolution_details || ''} className="block border rounded px-2 py-2 w-full mt-1" rows="3" /></label><button className="bg-black text-white rounded-lg px-4 py-2 md:col-span-2" type="submit">Save audited update</button></form>
          <div className="mt-5 border-t pt-4"><h4 className="font-semibold mb-2">Activity history</h4>{selected.activity.map((item) => <p key={item.activity_id} className="text-xs text-gray-500">{new Date(item.created_at).toLocaleString()} · {item.action} · {item.actor_name || 'System'}</p>)}</div>
        </div>
      </div>}
    </section>
  );
};

export default ComplaintManagement;
