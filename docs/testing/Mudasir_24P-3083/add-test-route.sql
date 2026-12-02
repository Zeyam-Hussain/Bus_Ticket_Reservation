WITH new_bus AS (
  INSERT INTO bus (bus_type, registration_number, total_capacity)
  VALUES ('AC', 'TEST-' || to_char(now(), 'MMDDHH24MISS'), 40)
  RETURNING bus_id
), new_seats AS (
  INSERT INTO seat (bus_id, seat_number)
  SELECT bus_id, n::text FROM new_bus, generate_series(1, 40) AS n
)
INSERT INTO route (bus_id, source_city, destination_city, departure_time, arrival_time, base_fare, min_fare, max_fare)
SELECT bus_id, 'Islamabad', 'Peshawar', now() + interval '7 days', now() + interval '7 days 3 hours', 1500, 1200, 2250
FROM new_bus
RETURNING route_id, bus_id;
